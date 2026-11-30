<?php

namespace App\Domain\StampCards\Actions;

use App\Domain\StampCards\Events\StampCardChanged;
use App\Domain\StampCards\Events\StampRewardUnlocked;
use App\Domain\StampCards\Models\StampCard;
use App\Domain\StampCards\Models\StampEvent;
use App\Domain\StampCards\Models\StampReward;
use App\Models\User;
use App\Support\Exceptions\DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Every change to a card goes through here: row-locked, idempotent (one key = one effect), with a history event,
 * rewards unlocked as stamps cross a milestone or complete the card (extra stamps carry over), and a
 * StampCardChanged event after commit so wallets refresh.
 */
class StampLedger
{
    public const MAX_PER_EVENT = 10;

    /** Add stamps. Returns the event (the existing one when the key was already used). */
    public function stamp(StampCard $card, int $qty, string $source = 'staff', ?Model $reference = null, ?User $user = null, ?string $key = null, ?string $note = null, ?int $branchId = null): StampEvent
    {
        $qty = max(1, min(self::MAX_PER_EVENT, $qty));
        if ($key && ($done = StampEvent::withoutGlobalScopes()->where('idempotency_key', $key)->first())) {
            return $done;
        }

        try {
            $event = $this->locked($card, fn (StampCard $card) => $this->applyStamps($card, $qty, $source, $reference, $user, $key, $note, $branchId));
        } catch (UniqueConstraintViolationException $e) {
            // The same visit raced in twice: the first one won.
            return StampEvent::withoutGlobalScopes()->where('idempotency_key', $key)->firstOrFail();
        }
        foreach ($event->unlocked ?? [] as $reward) {
            DB::afterCommit(fn () => StampRewardUnlocked::dispatch($reward->id, $card->tenant_id));
        }

        return $event;
    }

    protected function applyStamps(StampCard $card, int $qty, string $source, ?Model $reference, ?User $user, ?string $key, ?string $note, ?int $branchId): StampEvent
    {
        $program = $card->program;
        abort_unless($program, 404);
        $required = max(1, (int) $program->stamps_required);
        $milestones = $program->milestoneLabels();
        $balance = (int) $card->stamps;
        $unlocked = [];

        for ($i = 0; $i < $qty; $i++) {
            $balance++;
            if ($balance >= $required) {
                $unlocked[] = $this->reward($card, $program->getTranslations('reward'), null, $program->reward_validity_days);
                $balance = 0;
            } elseif (isset($milestones[$balance])) {
                $unlocked[] = $this->reward($card, $milestones[$balance], $balance, $program->reward_validity_days);
            }
        }

        $event = $this->event($card, 'stamp', $qty, $source, $reference, $user, $key, $note, $branchId, $balance);
        $card->forceFill([
            'stamps' => $balance,
            'lifetime_stamps' => $card->lifetime_stamps + $qty,
            'rewards_earned' => $card->rewards_earned + count($unlocked),
            'last_stamp_at' => now(),
        ])->save();
        foreach ($unlocked as $reward) {
            $this->event($card, 'reward', 0, 'system', $reward, null, null, null, $branchId, $balance);
        }
        $event->setRelation('unlocked', collect($unlocked));

        return $event;
    }

    /**
     * Take back stamps given for a refunded or voided visit. Never goes below zero: if the stamps already completed
     * the card and the reward is still unused, that reward is voided and the card restored instead.
     */
    public function reverse(StampCard $card, int $qty, ?Model $reference = null, ?string $key = null, ?User $user = null, string $note = 'refund'): ?StampEvent
    {
        if ($qty < 1 || ($key && StampEvent::withoutGlobalScopes()->where('idempotency_key', $key)->exists())) {
            return null;
        }

        return $this->locked($card, function (StampCard $card) use ($qty, $reference, $key, $user, $note) {
            $balance = (int) $card->stamps;
            $need = $qty;
            $voided = 0;
            while ($need > $balance) {
                $reward = $card->rewards()->where('status', 'available')->whereNull('at_stamp')->latest('id')->first();
                if (! $reward) {
                    break;
                }
                $reward->update(['status' => 'void']);
                $voided++;
                $balance += (int) $card->program->stamps_required;
            }
            $taken = min($need, $balance);
            $balance -= $taken;
            $event = $this->event($card, 'reversal', -$taken, 'system', $reference, $user, $key, $note, null, $balance);
            $card->forceFill([
                'stamps' => $balance,
                'lifetime_stamps' => max(0, $card->lifetime_stamps - $taken),
                'rewards_earned' => max(0, $card->rewards_earned - $voided),
            ])->save();

            return $event;
        });
    }

    /** Staff correction (+/-). Positive corrections can unlock rewards like normal stamps. */
    public function adjust(StampCard $card, int $delta, User $user, string $note, ?int $branchId = null): ?StampEvent
    {
        if ($delta === 0) {
            return null;
        }
        if ($delta > 0) {
            return $this->stamp($card, $delta, 'adjust', null, $user, null, $note, $branchId);
        }

        return $this->locked($card, function (StampCard $card) use ($delta, $user, $note, $branchId) {
            $taken = min(abs($delta), (int) $card->stamps);
            $balance = (int) $card->stamps - $taken;
            $event = $this->event($card, 'adjust', -$taken, 'adjust', null, $user, null, $note, $branchId, $balance);
            $card->forceFill(['stamps' => $balance, 'lifetime_stamps' => max(0, $card->lifetime_stamps - $taken)])->save();

            return $event;
        });
    }

    public function redeem(StampReward $reward, ?User $user, ?int $branchId = null, ?Model $on = null): StampReward
    {
        $card = $reward->card;

        return $this->locked($card, function (StampCard $card) use ($reward, $user, $branchId, $on) {
            $reward = StampReward::withoutGlobalScopes()->lockForUpdate()->findOrFail($reward->id);
            if (! $reward->isUsable()) {
                throw new DomainException(__('stamps.errors.reward_unavailable'));
            }
            $reward->forceFill([
                'status' => 'redeemed', 'redeemed_at' => now(), 'redeemed_by' => $user?->id, 'redeemed_branch_id' => $branchId,
                'redeemed_on_type' => $on?->getMorphClass(), 'redeemed_on_id' => $on?->getKey(),
            ])->save();
            $card->forceFill(['rewards_redeemed' => $card->rewards_redeemed + 1])->save();
            $this->event($card, 'redeem', 0, $user ? 'staff' : 'system', $reward, $user, 'redeem:'.$reward->id, null, $branchId, (int) $card->stamps);

            return $reward;
        });
    }

    /** Lapse a card's stamps after the programme's inactivity window. */
    public function expireStamps(StampCard $card): ?StampEvent
    {
        if ($card->stamps < 1) {
            return null;
        }

        return $this->locked($card, function (StampCard $card) {
            $taken = (int) $card->stamps;
            $event = $this->event($card, 'expire', -$taken, 'system', null, null, null, 'inactivity', null, 0);
            $card->forceFill(['stamps' => 0])->save();

            return $event;
        });
    }

    protected function reward(StampCard $card, array $label, ?int $at, ?int $validDays): StampReward
    {
        return StampReward::create([
            'tenant_id' => $card->tenant_id,
            'stamp_card_id' => $card->id,
            'label' => $label,
            'at_stamp' => $at,
            'status' => 'available',
            'expires_at' => $validDays ? now()->addDays($validDays)->endOfDay() : null,
        ]);
    }

    protected function event(StampCard $card, string $type, int $qty, string $source, ?Model $reference, ?User $user, ?string $key, ?string $note, ?int $branchId, int $balance): StampEvent
    {
        return StampEvent::create([
            'tenant_id' => $card->tenant_id,
            'stamp_card_id' => $card->id,
            'type' => $type,
            'qty' => $qty,
            'source' => $source,
            'reference_type' => $reference?->getMorphClass(),
            'reference_id' => $reference?->getKey(),
            'user_id' => $user?->id,
            'branch_id' => $branchId,
            'note' => $note ? mb_substr(strip_tags($note), 0, 190) : null,
            'idempotency_key' => $key,
            'balance_after' => $balance,
        ]);
    }

    /** Run $fn on a freshly locked copy of the card; bump its version and announce the change after commit. */
    protected function locked(StampCard $card, callable $fn): mixed
    {
        $result = DB::transaction(function () use ($card, $fn) {
            $fresh = StampCard::withoutGlobalScopes()->with('program')->lockForUpdate()->findOrFail($card->id);
            $out = $fn($fresh);
            $fresh->forceFill(['version' => $fresh->version + 1])->save();
            $card->setRawAttributes($fresh->getAttributes(), true);

            return $out;
        });
        DB::afterCommit(fn () => StampCardChanged::dispatch($card->id, $card->tenant_id));

        return $result;
    }
}
