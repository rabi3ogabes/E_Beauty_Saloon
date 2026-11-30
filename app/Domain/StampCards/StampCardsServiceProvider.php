<?php

namespace App\Domain\StampCards;

use App\Domain\Booking\Events\BookingCompleted;
use App\Domain\CRM\Models\Client;
use App\Domain\StampCards\Actions\AwardVisitStamps;
use App\Domain\StampCards\Events\StampCardChanged;
use App\Domain\StampCards\Events\StampRewardUnlocked;
use App\Domain\StampCards\Jobs\NotifyRewardUnlocked;
use App\Domain\StampCards\Jobs\RefreshWallets;
use App\Domain\StampCards\Models\StampCard;
use App\Domain\StampCards\Models\StampProgram;
use App\Domain\StampCards\Support\CardPresenter;
use App\Support\Account\AccountSections;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/** Digital stamp cards (module "stamp_cards"). */
class StampCardsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Client::resolveRelationUsing('stampCards', fn (Client $client) => $client->hasMany(StampCard::class));

        // A booking completed without a POS sale (e.g. paid online) is a visit too.
        Event::listen(BookingCompleted::class, function (BookingCompleted $e) {
            try {
                app(AwardVisitStamps::class)->forBooking($e->booking);
            } catch (\Throwable $ex) {
                report($ex); // never break a booking because of a stamp
            }
        });
        Event::listen(StampRewardUnlocked::class, fn (StampRewardUnlocked $e) => NotifyRewardUnlocked::dispatch($e->tenantId, $e->rewardId));
        Event::listen(StampCardChanged::class, fn (StampCardChanged $e) => RefreshWallets::dispatch($e->tenantId, $e->cardId));

        app(AccountSections::class)->register('cards', fn () => __('stamps.site.account_title'), 'ticket',
            function ($client) {
                $cards = StampCard::with('program')->where('client_id', $client->id)->get()->filter(fn ($c) => $c->program);

                return view('site.stamp-cards.account', [
                    'cards' => $cards->map(fn (StampCard $c) => ['model' => $c, 'data' => CardPresenter::make($c->program, $c), 'rewards' => $c->availableRewards()->count()]),
                    'more' => StampProgram::active()->whereNotIn('id', $cards->pluck('stamp_program_id'))->exists(),
                ])->render();
            }, order: 15, module: 'stamp_cards');
    }
}
