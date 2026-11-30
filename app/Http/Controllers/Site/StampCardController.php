<?php

namespace App\Http\Controllers\Site;

use App\Domain\StampCards\Actions\IssueCard;
use App\Domain\StampCards\Models\StampCard;
use App\Domain\StampCards\Models\StampProgram;
use App\Domain\StampCards\Support\CardPresenter;
use App\Domain\StampCards\Wallet\WalletManager;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/**
 * Client side of digital stamp cards: the sign-up page (/cards), the card itself (/card/{token}) with its
 * wallet buttons, and a tiny version endpoint so an open card refreshes itself after a stamp.
 */
class StampCardController extends Controller
{
    public function index(Request $request)
    {
        $client = $request->user('client');
        $programs = StampProgram::active()->orderBy('sort')->get();
        $mine = $client ? StampCard::where('client_id', $client->id)->get()->keyBy('stamp_program_id') : collect();

        return view('site.stamp-cards.index', [
            'programs' => $programs->map(fn (StampProgram $p) => [
                'model' => $p,
                'data' => CardPresenter::make($p, $mine->get($p->id), ['stamps' => 0, 'name' => $client?->name ?? __('stamps.site.your_name')]),
                'card' => $mine->get($p->id),
            ]),
            'client' => $client,
        ]);
    }

    /** Get a card (after sign-in). Idempotent: a second visit opens the existing card. */
    public function join(Request $request, StampProgram $program, IssueCard $issue)
    {
        abort_unless($program->is_active, 404);
        $card = $issue->handle($program, $request->user('client'), null, 'website');

        return redirect()->route('stamp-cards.show', $card)->with('status', __('stamps.site.welcome'));
    }

    public function show(Request $request, StampCard $card, WalletManager $wallets)
    {
        $card->loadMissing('program', 'client');
        abort_unless($card->program, 404);
        $locale = app()->getLocale();

        return response()->view('site.stamp-cards.show', [
            'card' => $card,
            'program' => $card->program,
            'data' => CardPresenter::make($card->program, $card),
            'rewards' => $card->availableRewards()->orderBy('id')->get(),
            'history' => $card->events()->whereIn('type', ['stamp', 'reward', 'redeem', 'reversal', 'adjust', 'expire'])->limit(8)->get(),
            'apple' => $wallets->apple()->enabled(),
            'google' => $wallets->google()->enabled(),
            'terms' => $card->program->getTranslation('terms', $locale, false) ?: $card->program->getTranslation('terms', 'en', false),
            'bookUrl' => tenant()->hasModule('booking') ? url('/book') : null,
        ])->header('X-Robots-Tag', 'noindex, nofollow')->header('Cache-Control', 'private, no-store');
    }

    /** Polled by an open card: reload when the card changed. */
    public function version(StampCard $card)
    {
        return response()->json(['v' => self::versionTag($card)])->header('Cache-Control', 'no-store');
    }

    /** Changes with every stamp and every design edit. */
    public static function versionTag(StampCard $card): string
    {
        return $card->version.'-'.($card->program?->updated_at?->timestamp ?? 0);
    }
}
