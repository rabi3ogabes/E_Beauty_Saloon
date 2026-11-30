<?php

namespace App\Domain\StampCards\Wallet;

use App\Domain\StampCards\Models\StampCard;
use App\Domain\StampCards\Models\WalletRegistration;
use App\Domain\StampCards\Models\WalletSettings;
use App\Domain\StampCards\Support\CardDesign;
use App\Domain\StampCards\Support\StripRenderer;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Apple Wallet store cards (.pkpass): pass.json + images, a SHA-1 manifest and a detached PKCS#7 signature made
 * with the platform's Pass Type ID certificate. Installed passes register with the PassKit web service on the
 * salon's domain; when a card changes we send an empty APNs push and the device fetches the new pass.
 */
class ApplePasses
{
    public const APNS_HOST = 'https://api.push.apple.com';

    public function __construct(protected StripRenderer $strips, protected WalletImages $images) {}

    public function settings(): WalletSettings
    {
        return WalletSettings::current();
    }

    public function enabled(): bool
    {
        $s = $this->settings();

        return $s->exists && $s->apple_enabled && filled($s->apple_pass_type_id) && filled($s->apple_team_id) && filled($s->apple_certificate);
    }

    public function passTypeId(): string
    {
        return (string) $this->settings()->apple_pass_type_id;
    }

    /** The pass as JSON (exposed for tests and for the admin check). */
    public function passJson(StampCard $card): array
    {
        $card->loadMissing('program.tenant', 'client');
        $program = $card->program;
        $tenant = $program->tenant ?? tenant();
        $locale = in_array($card->client?->locale, ['ar', 'en'], true) ? $card->client->locale : 'en';
        $t = fn (string $field) => $program->getTranslation($field, $locale, false) ?: $program->getTranslation($field, 'en', false);
        $design = CardDesign::normalize((array) $program->design);
        $rgb = fn (string $hex) => 'rgb('.implode(',', $this->images->rgb($hex)).')';
        $required = (int) $program->stamps_required;
        $rewards = $card->availableRewards()->orderBy('id')->get()
            ->map(fn ($r) => $r->getTranslation('label', $locale, false) ?: $r->getTranslation('label', 'en', false));

        $back = [
            ['key' => 'how', 'label' => __('stamps.site.how_title', [], $locale), 'value' => implode("\n", [
                __('stamps.site.how_1', [], $locale),
                trans_choice('stamps.site.how_2', $required, ['count' => $required], $locale),
                __('stamps.site.how_3', ['reward' => $t('reward')], $locale),
            ])],
        ];
        foreach ($program->milestoneLabels() as $at => $label) {
            $back[] = ['key' => 'milestone_'.$at, 'label' => '✦', 'value' => __('stamps.site.milestone', ['n' => $at, 'reward' => $label[$locale]], $locale)];
        }
        if ($terms = $t('terms')) {
            $back[] = ['key' => 'terms', 'label' => __('stamps.wallet.terms', [], $locale), 'value' => $terms];
        }
        $back[] = ['key' => 'link', 'label' => $tenant?->name ?? '', 'value' => $card->url(), 'attributedValue' => '<a href="'.e($card->url()).'">'.e(__('stamps.notify.open_card', [], $locale)).'</a>'];

        $pass = [
            'formatVersion' => 1,
            'passTypeIdentifier' => $this->passTypeId(),
            'teamIdentifier' => (string) $this->settings()->apple_team_id,
            'serialNumber' => $card->serial,
            'authenticationToken' => $card->auth_token,
            'webServiceURL' => $tenant ? $tenant->url('/wallet') : url('/wallet'),
            'organizationName' => Str::limit($tenant?->name ?? config('app.name'), 60, ''),
            'description' => Str::limit(($tenant?->name ?? '').' · '.$t('name'), 120, ''),
            'logoText' => $this->images->logo($program, 160, 50) ? null : Str::limit($design['wordmark'] ?: ($tenant?->name ?? ''), 24, ''),
            'backgroundColor' => $rgb($design['background']),
            'foregroundColor' => $rgb($design['text']),
            'labelColor' => $rgb($design['accent']),
            'sharingProhibited' => true,
            'barcodes' => [[
                'format' => 'PKBarcodeFormatQR', 'message' => $card->url(), 'messageEncoding' => 'iso-8859-1', 'altText' => $card->formattedCode(),
            ]],
            'storeCard' => [
                'headerFields' => [[
                    'key' => 'stamps', 'label' => mb_strtoupper($design['label_stamps'][$locale]), 'value' => $card->stamps.'/'.$required,
                    'changeMessage' => __('stamps.wallet.change_stamps', [], $locale), 'textAlignment' => 'PKTextAlignmentRight',
                ]],
                'secondaryFields' => [['key' => 'name', 'label' => mb_strtoupper($design['label_name'][$locale]), 'value' => (string) ($card->client?->name ?? '')]],
                'auxiliaryFields' => array_values(array_filter([
                    $rewards->isNotEmpty()
                        ? ['key' => 'ready', 'label' => mb_strtoupper(trans_choice('stamps.site.ready_title', $rewards->count(), ['count' => $rewards->count()], $locale)), 'value' => $rewards->implode(' · '), 'changeMessage' => '✦ %@']
                        : ($design['show_reward'] ? ['key' => 'reward', 'label' => mb_strtoupper(__('stamps.wallet.reward', [], $locale)), 'value' => $t('reward')] : null),
                ])),
                'backFields' => $back,
            ],
        ];

        return array_filter($pass, fn ($v) => $v !== null);
    }

    /** Build and sign the .pkpass archive. */
    public function build(StampCard $card): string
    {
        $card->loadMissing('program.tenant', 'client');
        $program = $card->program;
        $files = [
            'pass.json' => json_encode($this->passJson($card), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'icon.png' => $this->images->icon($program, 29),
            'icon@2x.png' => $this->images->icon($program, 58),
            'icon@3x.png' => $this->images->icon($program, 87),
            'strip.png' => $this->strips->render($program, $card, 375, 123),
            'strip@2x.png' => $this->strips->render($program, $card, 750, 246),
            'strip@3x.png' => $this->strips->render($program, $card, 1125, 369),
        ];
        if ($logo = $this->images->logo($program, 160, 50)) {
            $files['logo.png'] = $logo;
            $files['logo@2x.png'] = $this->images->logo($program, 320, 100);
            $files['logo@3x.png'] = $this->images->logo($program, 480, 150);
        }
        $manifest = json_encode(array_map('sha1', $files), JSON_UNESCAPED_SLASHES);
        $files['manifest.json'] = $manifest;
        $files['signature'] = $this->sign($manifest);

        $zipPath = tempnam(sys_get_temp_dir(), 'pkpass');
        $zip = new ZipArchive;
        $zip->open($zipPath, ZipArchive::OVERWRITE);
        foreach ($files as $name => $bytes) {
            $zip->addFromString($name, $bytes);
        }
        $zip->close();
        $out = (string) file_get_contents($zipPath);
        @unlink($zipPath);

        return $out;
    }

    /** Detached DER PKCS#7 signature of the manifest, including Apple's WWDR intermediate. */
    public function sign(string $manifest): string
    {
        [$cert, $key] = $this->credentials();
        $dir = $this->tempDir();
        try {
            file_put_contents("$dir/manifest", $manifest);
            $extra = null;
            if (filled($wwdr = $this->settings()->apple_wwdr)) {
                file_put_contents("$dir/wwdr.pem", $this->toPem($wwdr));
                $extra = "$dir/wwdr.pem";
            }
            $ok = $extra
                ? openssl_pkcs7_sign("$dir/manifest", "$dir/signature", $cert, $key, [], PKCS7_BINARY | PKCS7_DETACHED, $extra)
                : openssl_pkcs7_sign("$dir/manifest", "$dir/signature", $cert, $key, [], PKCS7_BINARY | PKCS7_DETACHED);
            if (! $ok) {
                throw new RuntimeException('Pass signing failed: '.openssl_error_string());
            }
            $smime = (string) file_get_contents("$dir/signature");
            // S/MIME → DER: the base64 body after the headers of the signature part.
            if (! preg_match('/filename="?smime\.p7s"?\s*\R\R(.+?)\R\R/s', $smime, $m)) {
                throw new RuntimeException('Unexpected signature format.');
            }

            return base64_decode(preg_replace('/\s+/', '', $m[1]));
        } finally {
            $this->cleanup($dir);
        }
    }

    /**
     * Certificate + private key from the uploaded .p12.
     *
     * @return array{0: \OpenSSLCertificate|string, 1: \OpenSSLAsymmetricKey|string}
     */
    public function credentials(): array
    {
        $s = $this->settings();
        $p12 = base64_decode((string) $s->apple_certificate, true);
        if (! $p12 || ! openssl_pkcs12_read($p12, $certs, (string) $s->apple_certificate_password)) {
            throw new RuntimeException('The Apple certificate could not be opened: check the password, or re-export the .p12 from Keychain with modern encryption. '.openssl_error_string());
        }

        return [$certs['cert'], $certs['pkey']];
    }

    /** Certificate details for the admin screen. */
    public function inspect(): array
    {
        [$cert] = $this->credentials();
        $info = openssl_x509_parse($cert) ?: [];
        $uid = $info['subject']['UID'] ?? null;

        return [
            'uid' => $uid,
            'team' => $info['subject']['OU'] ?? null,
            'expires' => isset($info['validTo_time_t']) ? Carbon::createFromTimestamp($info['validTo_time_t']) : null,
            'matches' => $uid === null || $uid === $this->passTypeId(),
        ];
    }

    /** Tell every device holding this card to fetch the new version. */
    public function push(StampCard $card): int
    {
        $tokens = WalletRegistration::where('pass_type_id', $this->passTypeId())->where('serial', $card->serial)->pluck('push_token')->unique();
        if ($tokens->isEmpty()) {
            return 0;
        }
        [$cert, $key] = $this->credentials();
        $dir = $this->tempDir();
        $sent = 0;
        try {
            openssl_x509_export($cert, $certPem);
            openssl_pkey_export($key, $keyPem);
            file_put_contents("$dir/cert.pem", $certPem);
            file_put_contents("$dir/key.pem", $keyPem);
            foreach ($tokens as $token) {
                $response = Http::withOptions(['cert' => "$dir/cert.pem", 'ssl_key' => "$dir/key.pem", 'version' => 2.0])
                    ->withHeaders(['apns-topic' => $this->passTypeId(), 'apns-push-type' => 'background', 'apns-priority' => '5'])
                    ->timeout(10)->withBody('{}', 'application/json')
                    ->post(self::APNS_HOST.'/3/device/'.$token);
                if ($response->status() === 410 || ($response->status() === 400 && $response->json('reason') === 'BadDeviceToken')) {
                    WalletRegistration::where('push_token', $token)->delete();
                } elseif ($response->successful()) {
                    $sent++;
                }
            }
        } finally {
            $this->cleanup($dir);
        }

        return $sent;
    }

    protected function toPem(string $cert): string
    {
        if (str_contains($cert, '-----BEGIN CERTIFICATE-----')) {
            return $cert;
        }
        $der = base64_decode($cert, true) ?: $cert;

        return "-----BEGIN CERTIFICATE-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END CERTIFICATE-----\n";
    }

    protected function tempDir(): string
    {
        $dir = storage_path('app/private/tmp/pkpass-'.Str::random(16));
        mkdir($dir, 0700, true);

        return $dir;
    }

    protected function cleanup(string $dir): void
    {
        foreach (glob($dir.'/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($dir);
    }
}
