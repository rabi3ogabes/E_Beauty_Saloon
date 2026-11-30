<?php

namespace App\Http\Controllers\Site;

use App\Domain\StampCards\Models\StampCard;
use App\Domain\StampCards\Models\StampProgram;
use App\Domain\StampCards\Support\StripRenderer;
use App\Domain\StampCards\Wallet\WalletImages;
use App\Domain\StampCards\Wallet\WalletManager;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/** Wallet downloads for a card: the signed Apple pass, the Google save link, and the images both wallets show. */
class WalletPassController extends Controller
{
    public function apple(StampCard $card, WalletManager $wallets)
    {
        abort_unless($wallets->apple()->enabled(), 404);
        $card->loadMissing('program');
        abort_unless($card->program, 404);
        try {
            $pkpass = $wallets->apple()->build($card);
        } catch (\Throwable $e) {
            report($e);

            return redirect()->route('stamp-cards.show', $card)->with('status', __('stamps.wallet.unavailable'));
        }
        $card->wallet_added_at ??= now();
        $card->saveQuietly();

        return response($pkpass, 200, [
            'Content-Type' => 'application/vnd.apple.pkpass',
            'Content-Disposition' => 'attachment; filename="card.pkpass"',
            'Cache-Control' => 'private, no-store',
            'Last-Modified' => $this->lastModified($card)->toRfc7231String(),
        ]);
    }

    public function google(StampCard $card, WalletManager $wallets)
    {
        abort_unless($wallets->google()->enabled(), 404);
        $card->loadMissing('program');
        abort_unless($card->program, 404);
        try {
            $url = $wallets->google()->saveUrl($card);
        } catch (\Throwable $e) {
            report($e);

            return redirect()->route('stamp-cards.show', $card)->with('status', __('stamps.wallet.unavailable'));
        }
        $card->wallet_added_at ??= now();
        $card->saveQuietly();

        return redirect()->away($url);
    }

    /** The stamp strip: Apple size by default, Google hero with ?for=google. */
    public function strip(Request $request, StampCard $card, StripRenderer $renderer)
    {
        $card->loadMissing('program');
        abort_unless($card->program, 404);
        [$w, $h] = $request->query('for') === 'google' ? [1032, 336] : [750, 246];
        $key = 'stamp-strip:'.$card->id.':'.$card->version.':'.$card->program->updated_at?->timestamp.':'.$w;
        $png = Cache::remember($key, now()->addDay(), fn () => $renderer->render($card->program, $card, $w, $h));

        return response($png, 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=300']);
    }

    /** The card's logo for Google Wallet (square, on the card colour). */
    public function logo(StampProgram $program, WalletImages $images)
    {
        $key = 'stamp-logo:'.$program->id.':'.$program->updated_at?->timestamp;
        $png = Cache::remember($key, now()->addDay(), fn () => $images->icon($program, 660));

        return response($png, 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=86400']);
    }

    public static function lastModified(StampCard $card): Carbon
    {
        $times = array_filter([$card->updated_at, $card->program?->updated_at]);

        return collect($times)->max() ?? now();
    }
}
