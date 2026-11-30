<?php

namespace App\Domain\StampCards\Actions;

use App\Domain\Booking\Models\Booking;
use App\Domain\Catalog\Models\Service;
use App\Domain\CRM\Models\Client;
use App\Domain\POS\Models\Sale;
use App\Domain\StampCards\Models\StampCard;
use App\Domain\StampCards\Models\StampEvent;
use App\Domain\StampCards\Models\StampProgram;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Turns a completed visit into stamps, per active programme and its rules. A visit is a POS sale, or a booking
 * completed without one (e.g. paid online). Both paths share one key per booking, so a visit stamps exactly once.
 */
class AwardVisitStamps
{
    public function __construct(protected StampLedger $ledger, protected IssueCard $issue) {}

    /** @return list<StampEvent> */
    public function forSale(Sale $sale, ?User $cashier = null): array
    {
        if (! $sale->client_id || ! $this->enabled()) {
            return [];
        }
        $lines = $sale->items()->get()->filter(fn ($i) => $i->sellable_type === (new Service)->getMorphClass())
            ->map(fn ($i) => ['service_id' => (int) $i->sellable_id, 'qty' => max(0, (int) $i->qty - (int) $i->refunded_qty)]);
        $visit = $sale->booking_id ? 'booking:'.$sale->booking_id : 'sale:'.$sale->id;

        return $this->award($sale->client, $lines, (int) $sale->total - (int) $sale->tips, $visit, $sale, 'pos', $cashier, $sale->branch_id);
    }

    /** @return list<StampEvent> */
    public function forBooking(Booking $booking): array
    {
        if (! $booking->client_id || ! $this->enabled()) {
            return [];
        }
        // Settled at the POS: the sale stamps (with its real lines and price).
        if (Sale::withoutGlobalScopes()->where('booking_id', $booking->id)->whereNotIn('status', ['draft', 'voided'])->exists()) {
            return [];
        }
        $items = $booking->items()->get();
        $lines = $items->map(fn ($i) => ['service_id' => (int) $i->service_id, 'qty' => 1]);

        return $this->award($booking->client, $lines, (int) $items->sum('price'), 'booking:'.$booking->id, $booking, 'booking', null, $booking->branch_id);
    }

    /** A refunded or voided sale gives its stamps back. */
    public function reverseSale(Sale $sale, ?User $user = null): void
    {
        if (! $sale->client_id) {
            return;
        }
        $visit = $sale->booking_id ? 'booking:'.$sale->booking_id : 'sale:'.$sale->id;
        StampEvent::withoutGlobalScopes()->where('tenant_id', $sale->tenant_id)->where('type', 'stamp')
            ->where('idempotency_key', 'like', 'visit:%:'.$visit)->get()
            ->each(function (StampEvent $e) use ($sale, $user) {
                $card = StampCard::withoutGlobalScopes()->find($e->stamp_card_id);
                if ($card) {
                    $this->ledger->reverse($card, (int) $e->qty, $sale, 'reverse:'.$e->idempotency_key, $user);
                }
            });
    }

    /**
     * @param  Collection<int, array{service_id: int, qty: int}>  $lines
     * @return list<StampEvent>
     */
    protected function award(?Client $client, Collection $lines, int $spend, string $visit, Model $reference, string $source, ?User $user, ?int $branchId): array
    {
        if (! $client) {
            return [];
        }
        $categories = Service::withoutGlobalScopes()->whereIn('id', $lines->pluck('service_id')->unique())->pluck('service_category_id', 'id');
        $events = [];
        foreach (StampProgram::query()->active()->orderBy('sort')->get() as $program) {
            $qty = $this->stampsFor($program, $lines, $categories->all(), $spend);
            if ($qty < 1) {
                continue;
            }
            $card = StampCard::query()->where('stamp_program_id', $program->id)->where('client_id', $client->id)->first();
            if (! $card) {
                if (! $program->auto_issue) {
                    continue;
                }
                $card = $this->issue->handle($program, $client, $user, $source);
            }
            $events[] = $this->ledger->stamp($card, $qty, $source, $reference, $user, "visit:{$program->id}:{$visit}", null, $branchId);
        }

        return $events;
    }

    /** How many stamps a visit earns in a programme (0 when it does not qualify). */
    public function stampsFor(StampProgram $program, Collection $lines, array $categoryOf, int $spend): int
    {
        if ($spend < (int) $program->min_spend) {
            return 0;
        }
        $serviceIds = array_map('intval', (array) $program->service_ids);
        $categoryIds = array_map('intval', (array) $program->category_ids);
        $qualifying = match ($program->earn_on) {
            'services' => $lines->filter(fn ($l) => in_array($l['service_id'], $serviceIds, true)),
            'categories' => $lines->filter(fn ($l) => in_array((int) ($categoryOf[$l['service_id']] ?? 0), $categoryIds, true)),
            default => $lines,
        };
        $count = (int) $qualifying->sum('qty');
        if ($program->earn_on === 'any_visit') {
            // Any visit counts, even a retail-only one; per-service mode counts the services.
            return $program->earn_mode === 'per_service' ? min(StampLedger::MAX_PER_EVENT, $count) : 1;
        }

        return $count < 1 ? 0 : ($program->earn_mode === 'per_service' ? min(StampLedger::MAX_PER_EVENT, $count) : 1);
    }

    protected function enabled(): bool
    {
        return (bool) tenant()?->hasModule('stamp_cards');
    }
}
