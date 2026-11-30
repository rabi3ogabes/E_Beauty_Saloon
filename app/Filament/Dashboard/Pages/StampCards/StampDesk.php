<?php

namespace App\Filament\Dashboard\Pages\StampCards;

use App\Domain\CRM\Models\Client;
use App\Domain\Messaging\DTOs\OutboundMessage;
use App\Domain\Messaging\MessagingManager;
use App\Domain\StampCards\Actions\IssueCard;
use App\Domain\StampCards\Actions\StampLedger;
use App\Domain\StampCards\Models\StampCard;
use App\Domain\StampCards\Models\StampEvent;
use App\Domain\StampCards\Models\StampProgram;
use App\Domain\StampCards\Models\StampReward;
use App\Domain\StampCards\Support\CardPresenter;
use App\Support\Exceptions\DomainException;
use App\Support\Tenancy\TenantContext;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Url;

/**
 * Reception's stamp desk: scan a client's card (or type the code, name or phone), then stamp, redeem, correct,
 * issue a card or send the link. A second stamp on the same card within 2 minutes asks for confirmation.
 */
class StampDesk extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQrCode;

    protected static ?int $navigationSort = 46;

    protected static ?string $slug = 'stamp-cards/desk';

    protected string $view = 'filament.stamp-cards.desk';

    public string $query = '';

    #[Url(as: 'client')]
    public ?int $clientId = null;

    /** Card id waiting for "stamp again?" confirmation. */
    public ?int $confirmCard = null;

    public array $qty = [];

    public ?int $adjusting = null;

    public int $adjustDelta = -1;

    public string $adjustNote = '';

    /** Last success shown as a celebration banner. */
    public ?array $flash = null;

    public static function canAccess(): bool
    {
        return StampCardsAccess::desk();
    }

    public static function getNavigationGroup(): ?string
    {
        return __('salon.nav.clients');
    }

    public static function getNavigationLabel(): string
    {
        return __('stamps.desk.nav');
    }

    public function getTitle(): string
    {
        return __('stamps.desk.title');
    }

    public function getSubheading(): ?string
    {
        return __('stamps.desk.subtitle');
    }

    /** A scan or a typed code: card link, raw token or XXXX-XXXX code. */
    public function lookup(string $raw): void
    {
        $this->throttle();
        $raw = trim($raw);
        $token = preg_match('#/card/([A-Za-z0-9]{20,64})#', $raw, $m) ? $m[1] : (preg_match('/^[A-Za-z0-9]{40}$/', $raw) ? $raw : null);
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $raw));
        $card = $token ? StampCard::where('token', $token)->first() : (strlen($code) === 8 ? StampCard::where('code', $code)->first() : null);
        if (! $card) {
            $this->query = $raw;
            Notification::make()->warning()->title(__('stamps.desk.not_found'))->send();

            return;
        }
        $this->select($card->client_id);
    }

    public function select(int $clientId): void
    {
        $this->clientId = Client::findOrFail($clientId)->id;
        $this->query = '';
        $this->confirmCard = null;
        $this->adjusting = null;
        $this->flash = null;
    }

    public function clear(): void
    {
        $this->clientId = null;
        $this->flash = null;
        $this->confirmCard = null;
    }

    public function stamp(int $cardId, bool $force = false): void
    {
        abort_if(tenant()?->isReadOnly(), 423);
        $card = $this->card($cardId);
        abort_unless($card->program?->is_active, 422);
        $qty = max(1, min(StampLedger::MAX_PER_EVENT, (int) ($this->qty[$cardId] ?? 1)));
        $recent = StampEvent::where('stamp_card_id', $card->id)->where('type', 'stamp')->where('created_at', '>=', now()->subMinutes(2))->exists();
        if ($recent && ! $force) {
            $this->confirmCard = $card->id;

            return;
        }
        $event = app(StampLedger::class)->stamp($card, $qty, 'staff', null, auth()->user(), null, null, app(TenantContext::class)->branchId());
        $card->refresh();
        $unlocked = collect($event->unlocked ?? []);
        $this->flash = [
            'card' => $card->id,
            'title' => $unlocked->isNotEmpty()
                ? __('stamps.desk.reward_unlocked', ['reward' => $unlocked->first()->getTranslation('label', app()->getLocale(), false) ?: $unlocked->first()->getTranslation('label', 'en', false)])
                : trans_choice('stamps.desk.stamped', $qty, ['count' => $qty, 'progress' => $card->stamps.'/'.$card->program->stamps_required]),
            'reward' => $unlocked->isNotEmpty(),
        ];
        $this->confirmCard = null;
        $this->qty[$cardId] = 1;
    }

    public function redeem(int $rewardId): void
    {
        abort_if(tenant()?->isReadOnly(), 423);
        $reward = StampReward::with('card')->findOrFail($rewardId);
        abort_unless($reward->card && (int) $reward->card->client_id === (int) $this->clientId, 403);
        try {
            app(StampLedger::class)->redeem($reward, auth()->user(), app(TenantContext::class)->branchId());
        } catch (DomainException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();

            return;
        }
        $this->flash = ['card' => $reward->stamp_card_id, 'title' => __('stamps.desk.redeemed', ['reward' => $reward->getTranslation('label', app()->getLocale(), false) ?: $reward->getTranslation('label', 'en', false)]), 'reward' => false];
    }

    public function startAdjust(int $cardId): void
    {
        $this->card($cardId);
        $this->adjusting = $cardId;
        $this->adjustDelta = -1;
        $this->adjustNote = '';
    }

    public function adjust(): void
    {
        abort_if(tenant()?->isReadOnly() || ! $this->adjusting, 423);
        $this->validate(['adjustDelta' => ['required', 'integer', 'between:-20,20', 'not_in:0'], 'adjustNote' => ['required', 'string', 'min:3', 'max:190']], [], [
            'adjustDelta' => __('stamps.desk.adjust_by'), 'adjustNote' => __('stamps.desk.adjust_reason'),
        ]);
        app(StampLedger::class)->adjust($this->card($this->adjusting), (int) $this->adjustDelta, auth()->user(), $this->adjustNote, app(TenantContext::class)->branchId());
        Notification::make()->success()->title(__('stamps.desk.adjusted'))->send();
        $this->adjusting = null;
    }

    public function issue(int $programId): void
    {
        abort_if(tenant()?->isReadOnly(), 423);
        $program = StampProgram::active()->findOrFail($programId);
        $card = app(IssueCard::class)->handle($program, Client::findOrFail($this->clientId), auth()->user());
        $this->flash = ['card' => $card->id, 'title' => __('stamps.desk.issued'), 'reward' => false];
    }

    public function sendLink(int $cardId): void
    {
        $this->throttle('send', 6);
        $card = $this->card($cardId)->loadMissing('client', 'program');
        $client = $card->client;
        if (! $client?->phone) {
            Notification::make()->warning()->title(__('stamps.desk.no_phone'))->send();

            return;
        }
        $locale = in_array($client->locale, ['ar', 'en'], true) ? $client->locale : 'en';
        $vars = ['name' => $client->firstName(), 'salon' => tenant()->name, 'url' => $card->url(),
            'card' => $card->program->getTranslation('name', $locale, false) ?: $card->program->getTranslation('name', 'en', false)];
        $body = __('stamps.notify.card_body', $vars, $locale);
        [$channel] = app(MessagingManager::class)->sendWithFallback(['whatsapp', 'sms'], fn ($ch) => new OutboundMessage(
            to: $client->phone, body: $body, template: $ch === 'whatsapp' ? 'stamp_card_link' : null, variables: $vars,
            buttons: $ch === 'whatsapp' ? [['type' => 'url', 'text' => __('stamps.notify.open_card', [], $locale), 'url' => $card->url()]] : [],
            locale: $locale, meta: ['type' => 'stamp_card_link', 'card_id' => $card->id],
        ));
        $channel
            ? Notification::make()->success()->title(__('stamps.desk.link_sent', ['channel' => strtoupper($channel)]))->send()
            : Notification::make()->danger()->title(__('stamps.desk.link_failed'))->send();
    }

    protected function card(int $id): StampCard
    {
        $card = StampCard::with('program')->findOrFail($id);
        abort_unless((int) $card->client_id === (int) $this->clientId, 403);

        return $card;
    }

    protected function throttle(string $what = 'lookup', int $max = 60): void
    {
        $key = 'stamp-desk:'.$what.':'.auth()->id();
        abort_if(RateLimiter::tooManyAttempts($key, $max), 429);
        RateLimiter::hit($key, 60);
    }

    protected function getViewData(): array
    {
        $results = collect();
        $q = trim($this->query);
        if (! $this->clientId && mb_strlen($q) >= 2) {
            $digits = preg_replace('/\D/', '', $q);
            $results = Client::query()
                ->where(fn ($w) => $w->where('name', 'like', '%'.$q.'%')->when(strlen($digits) >= 4, fn ($x) => $x->orWhere('phone', 'like', '%'.$digits.'%')))
                ->withCount('stampCards')->orderBy('name')->limit(8)->get();
        }

        $client = $this->clientId ? Client::find($this->clientId) : null;
        $cards = $client ? StampCard::with(['program', 'events' => fn ($q) => $q->with('user')->limit(6)])->where('client_id', $client->id)->get() : collect();
        $missing = $client ? StampProgram::active()->whereNotIn('id', $cards->pluck('stamp_program_id'))->orderBy('sort')->get() : collect();

        return [
            'results' => $results,
            'client' => $client,
            'cards' => $cards->map(fn (StampCard $card) => [
                'model' => $card,
                'html' => Blade::render('<x-stamp-card :data="$data" size="sm" />', ['data' => CardPresenter::make($card->program, $card)]),
                'rewards' => $card->availableRewards()->get(),
                'history' => $card->events,
            ]),
            'missing' => $missing,
            'programs' => StampProgram::active()->count(),
        ];
    }
}
