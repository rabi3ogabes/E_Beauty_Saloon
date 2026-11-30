<?php

namespace App\Http\Controllers\Site;

use App\Domain\StampCards\Models\StampCard;
use App\Domain\StampCards\Models\WalletRegistration;
use App\Domain\StampCards\Wallet\ApplePasses;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Apple's PassKit web service (https://developer.apple.com/documentation/walletpasses/adding-a-web-service-to-update-passes),
 * served on the salon's own domain under /wallet/v1. Devices authenticate with the pass's authenticationToken.
 */
class PassKitController extends Controller
{
    public function __construct(protected ApplePasses $apple) {}

    public function register(Request $request, string $device, string $passType, string $serial)
    {
        $card = $this->authorizedCard($request, $passType, $serial);
        $pushToken = (string) $request->json('pushToken');
        abort_unless(preg_match('/^[A-Za-z0-9]{16,200}$/', $pushToken) && preg_match('/^[A-Za-z0-9]{1,128}$/', $device), 400);
        $registration = WalletRegistration::firstOrNew(['device_library_id' => $device, 'pass_type_id' => $passType, 'serial' => $card->serial]);
        $created = ! $registration->exists;
        $registration->push_token = $pushToken;
        $registration->save();
        if ($created && ! $card->wallet_added_at) {
            $card->forceFill(['wallet_added_at' => now()])->saveQuietly();
        }

        return response('', $created ? 201 : 200);
    }

    public function unregister(Request $request, string $device, string $passType, string $serial)
    {
        $card = $this->authorizedCard($request, $passType, $serial);
        WalletRegistration::where(['device_library_id' => $device, 'pass_type_id' => $passType, 'serial' => $card->serial])->delete();

        return response('', 200);
    }

    /** Serial numbers on this device (for this salon) that changed since the tag the device last saw. */
    public function serials(Request $request, string $device, string $passType)
    {
        abort_unless($this->apple->enabled() && $passType === $this->apple->passTypeId(), 404);
        $serials = WalletRegistration::where('device_library_id', $device)->where('pass_type_id', $passType)->pluck('serial');
        if ($serials->isEmpty()) {
            return response('', 404);
        }
        $since = is_numeric($request->query('passesUpdatedSince')) ? Carbon::createFromTimestamp((int) $request->query('passesUpdatedSince')) : null;
        $cards = StampCard::with('program')->whereIn('serial', $serials)->get()
            ->map(fn (StampCard $c) => ['serial' => $c->serial, 'at' => WalletPassController::lastModified($c)]);
        $changed = $since ? $cards->filter(fn ($c) => $c['at']->gt($since)) : $cards;
        if ($changed->isEmpty()) {
            return response('', 204);
        }

        return response()->json([
            'serialNumbers' => $changed->pluck('serial')->values(),
            'lastUpdated' => (string) $cards->max(fn ($c) => $c['at']->timestamp),
        ]);
    }

    public function pass(Request $request, string $passType, string $serial)
    {
        $card = $this->authorizedCard($request, $passType, $serial);
        $modified = WalletPassController::lastModified($card);
        $since = $request->header('If-Modified-Since');
        if ($since && ($t = strtotime($since)) && $modified->timestamp <= $t) {
            return response('', 304);
        }

        return response($this->apple->build($card), 200, [
            'Content-Type' => 'application/vnd.apple.pkpass',
            'Last-Modified' => $modified->toRfc7231String(),
            'Cache-Control' => 'no-store',
        ]);
    }

    public function log(Request $request)
    {
        foreach (array_slice((array) $request->json('logs'), 0, 20) as $line) {
            Log::info('PassKit: '.mb_substr((string) $line, 0, 500));
        }

        return response('', 200);
    }

    protected function authorizedCard(Request $request, string $passType, string $serial): StampCard
    {
        abort_unless($this->apple->enabled() && $passType === $this->apple->passTypeId(), 404);
        $card = StampCard::with('program', 'client')->where('serial', $serial)->first();
        $token = (string) str($request->header('Authorization'))->after('ApplePass ');
        abort_unless($card && $token !== '' && hash_equals((string) $card->auth_token, $token), 401);

        return $card;
    }
}
