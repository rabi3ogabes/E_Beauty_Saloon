<?php

namespace App\Domain\StampCards\Wallet;

use App\Domain\StampCards\Models\StampCard;
use App\Domain\StampCards\Models\StampProgram;
use App\Domain\StampCards\Models\WalletSettings;
use App\Domain\StampCards\Support\CardDesign;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Google Wallet loyalty cards. "Add to Google Wallet" is a signed save-JWT carrying the class (one per salon card)
 * and the object (one per client card); later changes PATCH the object through the Wallet API so it updates on
 * the phone. Signed with the platform's service account; nothing here works until the admin connects it.
 */
class GoogleWallet
{
    public const API = 'https://walletobjects.googleapis.com/walletobjects/v1';

    public const SCOPE = 'https://www.googleapis.com/auth/wallet_object.issuer';

    public function __construct(protected WalletImages $images) {}

    public function settings(): WalletSettings
    {
        return WalletSettings::current();
    }

    public function enabled(): bool
    {
        $s = $this->settings();

        return $s->exists && $s->google_enabled && filled($s->google_issuer_id) && filled(data_get($s->google_service_account, 'private_key'));
    }

    public function classId(StampProgram $program): string
    {
        return $this->settings()->google_issuer_id.'.luxe_t'.$program->tenant_id.'_p'.$program->id;
    }

    public function objectId(StampCard $card): string
    {
        return $this->settings()->google_issuer_id.'.luxe_'.str_replace('-', '', $card->serial);
    }

    public function classPayload(StampProgram $program): array
    {
        $tenant = $program->tenant ?? tenant();
        $design = CardDesign::normalize((array) $program->design);
        $name = fn (string $l) => $program->getTranslation('name', $l, false) ?: $program->getTranslation('name', 'en', false);

        return [
            'id' => $this->classId($program),
            'issuerName' => Str::limit($tenant?->name ?? config('app.name'), 20, ''),
            'programName' => Str::limit($name('en'), 20, ''),
            'localizedProgramName' => $this->localized($name('en'), $name('ar')),
            'programLogo' => ['sourceUri' => ['uri' => $this->logoUrl($program)], 'contentDescription' => $this->localized($tenant?->name ?? '', $tenant?->name ?? '')],
            'hexBackgroundColor' => $design['background'],
            'reviewStatus' => 'UNDER_REVIEW',
            'multipleDevicesAndHoldersAllowedStatus' => 'ONE_USER_ALL_DEVICES',
            'countryCode' => 'QA',
        ];
    }

    public function objectPayload(StampCard $card): array
    {
        $card->loadMissing('program.tenant', 'client');
        $program = $card->program;
        $locale = in_array($card->client?->locale, ['ar', 'en'], true) ? $card->client->locale : 'en';
        $design = CardDesign::normalize((array) $program->design);
        $t = fn (string $field) => $program->getTranslation($field, $locale, false) ?: $program->getTranslation($field, 'en', false);
        $rewards = $card->availableRewards()->orderBy('id')->get()
            ->map(fn ($r) => $r->getTranslation('label', $locale, false) ?: $r->getTranslation('label', 'en', false));
        $modules = [['id' => 'reward', 'header' => __('stamps.wallet.reward', [], $locale), 'body' => $t('reward')]];
        if ($rewards->isNotEmpty()) {
            array_unshift($modules, ['id' => 'ready', 'header' => trans_choice('stamps.site.ready_title', $rewards->count(), ['count' => $rewards->count()], $locale), 'body' => $rewards->implode(' · ')]);
        }
        if ($terms = $t('terms')) {
            $modules[] = ['id' => 'terms', 'header' => __('stamps.wallet.terms', [], $locale), 'body' => Str::limit($terms, 500)];
        }

        return [
            'id' => $this->objectId($card),
            'classId' => $this->classId($program),
            'state' => 'ACTIVE',
            'accountId' => $card->formattedCode(),
            'accountName' => (string) ($card->client?->name ?? ''),
            'loyaltyPoints' => ['label' => $design['label_stamps'][$locale], 'balance' => ['string' => $card->stamps.'/'.$program->stamps_required]],
            'barcode' => ['type' => 'QR_CODE', 'value' => $card->url(), 'alternateText' => $card->formattedCode()],
            'heroImage' => ['sourceUri' => ['uri' => $this->absolute($program, route('stamp-cards.strip', ['card' => $card, 'for' => 'google', 'v' => $card->version.'-'.$program->updated_at?->timestamp], false))]],
            'hexBackgroundColor' => $design['background'],
            'textModulesData' => $modules,
            'linksModuleData' => ['uris' => [['uri' => $card->url(), 'description' => __('stamps.notify.open_card', [], $locale), 'id' => 'card']]],
        ];
    }

    /** The "Add to Google Wallet" link. */
    public function saveUrl(StampCard $card): string
    {
        $card->loadMissing('program.tenant', 'client');
        $tenant = $card->program->tenant ?? tenant();
        $jwt = $this->jwt([
            'iss' => $this->clientEmail(),
            'aud' => 'google',
            'typ' => 'savetowallet',
            'iat' => time(),
            'origins' => array_values(array_filter([$tenant ? rtrim($tenant->url('/'), '/') : null])),
            'payload' => [
                'loyaltyClasses' => [$this->classPayload($card->program)],
                'loyaltyObjects' => [$this->objectPayload($card)],
            ],
        ]);
        if (! $card->google_object_id) {
            $card->forceFill(['google_object_id' => $this->objectId($card)])->saveQuietly();
        }

        return 'https://pay.google.com/gp/v/save/'.$jwt;
    }

    /** Push the card's current state to Google. A card the client never saved is simply skipped. */
    public function update(StampCard $card): bool
    {
        $response = Http::withToken($this->accessToken())->timeout(15)
            ->patch(self::API.'/loyaltyObject/'.rawurlencode($this->objectId($card)), $this->objectPayload($card));
        if ($response->status() === 404) {
            return false;
        }
        $response->throw();

        return true;
    }

    /** Keep the class (name, colour, logo) in step with the designer. */
    public function updateClass(StampProgram $program): bool
    {
        $token = $this->accessToken();
        $url = self::API.'/loyaltyClass/'.rawurlencode($this->classId($program));
        $response = Http::withToken($token)->timeout(15)->patch($url, $this->classPayload($program));
        if ($response->status() === 404) {
            return false;
        }
        $response->throw();

        return true;
    }

    /** Admin check: can we get a token and does the issuer answer? */
    public function check(): void
    {
        Cache::forget($this->tokenKey());
        Http::withToken($this->accessToken())->timeout(15)->get(self::API.'/issuer/'.rawurlencode((string) $this->settings()->google_issuer_id))->throw();
    }

    public function accessToken(): string
    {
        return Cache::remember($this->tokenKey(), now()->addMinutes(50), function () {
            $now = time();
            $assertion = $this->jwt(['iss' => $this->clientEmail(), 'scope' => self::SCOPE, 'aud' => 'https://oauth2.googleapis.com/token', 'iat' => $now, 'exp' => $now + 3600]);
            $response = Http::asForm()->timeout(15)->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $assertion,
            ]);
            if (! $response->successful() || ! $response->json('access_token')) {
                throw new RuntimeException('Google sign-in failed: '.($response->json('error_description') ?? $response->json('error') ?? $response->status()));
            }

            return (string) $response->json('access_token');
        });
    }

    public function jwt(array $claims): string
    {
        $key = openssl_pkey_get_private((string) data_get($this->settings()->google_service_account, 'private_key'));
        if (! $key) {
            throw new RuntimeException('The Google service account key could not be read.');
        }
        $b64 = fn (string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        $header = ['alg' => 'RS256', 'typ' => 'JWT'];
        if ($kid = data_get($this->settings()->google_service_account, 'private_key_id')) {
            $header['kid'] = $kid;
        }
        $input = $b64(json_encode($header)).'.'.$b64(json_encode($claims, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        openssl_sign($input, $signature, $key, OPENSSL_ALGO_SHA256);

        return $input.'.'.$b64($signature);
    }

    protected function clientEmail(): string
    {
        return (string) data_get($this->settings()->google_service_account, 'client_email');
    }

    protected function tokenKey(): string
    {
        return 'google-wallet-token:'.sha1($this->clientEmail());
    }

    protected function logoUrl(StampProgram $program): string
    {
        return $this->absolute($program, route('stamp-cards.logo', ['program' => $program->id, 'v' => $program->updated_at?->timestamp], false));
    }

    /** Wallet servers fetch images from the salon's own domain (also from queued jobs, where url() is the platform). */
    protected function absolute(StampProgram $program, string $path): string
    {
        $tenant = $program->tenant ?? tenant();

        return $tenant ? $tenant->url($path) : url($path);
    }

    protected function localized(string $en, string $ar): array
    {
        return [
            'defaultValue' => ['language' => 'en', 'value' => $en ?: $ar],
            'translatedValues' => [['language' => 'ar', 'value' => $ar ?: $en]],
        ];
    }
}
