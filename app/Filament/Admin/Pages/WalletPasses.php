<?php

namespace App\Filament\Admin\Pages;

use App\Domain\StampCards\Models\WalletSettings;
use App\Domain\StampCards\Wallet\ApplePasses;
use App\Domain\StampCards\Wallet\GoogleWallet;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Livewire\WithFileUploads;

/**
 * Platform admin: connect Apple Wallet (Pass Type ID certificate) and Google Wallet (issuer + service account) once
 * for every salon. Secrets are encrypted at rest, never shown again, and each side can be tested in one tap.
 */
class WalletPasses extends Page
{
    use WithFileUploads;

    protected static ?string $slug = 'wallet-passes';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWallet;

    protected static ?int $navigationSort = 30;

    protected string $view = 'filament.admin.wallet.settings';

    public bool $appleEnabled = false;

    public string $passTypeId = '';

    public string $teamId = '';

    public string $certificatePassword = '';

    public $certificate = null;

    public $wwdr = null;

    public bool $googleEnabled = false;

    public string $issuerId = '';

    public $serviceAccount = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('platform.billing.manage') ?? false;
    }

    public static function getNavigationGroup(): ?string
    {
        return __('salon.nav.platform');
    }

    public static function getNavigationLabel(): string
    {
        return __('stamps.wallet.nav');
    }

    public function getTitle(): string
    {
        return __('stamps.wallet.title');
    }

    public function getSubheading(): ?string
    {
        return __('stamps.wallet.subtitle');
    }

    public function mount(): void
    {
        $s = WalletSettings::current();
        $this->appleEnabled = (bool) $s->apple_enabled;
        $this->passTypeId = (string) $s->apple_pass_type_id;
        $this->teamId = (string) $s->apple_team_id;
        $this->googleEnabled = (bool) $s->google_enabled;
        $this->issuerId = (string) $s->google_issuer_id;
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->validate([
            'passTypeId' => ['nullable', 'required_if:appleEnabled,true', 'regex:/^pass\.[A-Za-z0-9.\-]{3,120}$/'],
            'teamId' => ['nullable', 'required_if:appleEnabled,true', 'regex:/^[A-Z0-9]{10}$/'],
            'certificatePassword' => ['nullable', 'string', 'max:200'],
            'certificate' => ['nullable', 'file', 'max:64'],
            'wwdr' => ['nullable', 'file', 'max:16'],
            'issuerId' => ['nullable', 'required_if:googleEnabled,true', 'regex:/^[0-9]{6,25}$/'],
            'serviceAccount' => ['nullable', 'file', 'max:16'],
        ], [], [
            'passTypeId' => __('stamps.wallet.pass_type_id'), 'teamId' => __('stamps.wallet.team_id'), 'issuerId' => __('stamps.wallet.issuer_id'),
            'certificate' => __('stamps.wallet.certificate'), 'serviceAccount' => __('stamps.wallet.service_account'),
        ]);

        $s = WalletSettings::current();
        $s->apple_pass_type_id = $this->passTypeId ?: null;
        $s->apple_team_id = $this->teamId ?: null;
        $s->google_issuer_id = $this->issuerId ?: null;

        if ($this->certificate) {
            $p12 = (string) file_get_contents($this->certificate->getRealPath());
            $password = $this->certificatePassword !== '' ? $this->certificatePassword : (string) $s->apple_certificate_password;
            if (! @openssl_pkcs12_read($p12, $certs, $password)) {
                throw ValidationException::withMessages(['certificate' => __('stamps.wallet.invalid_p12')]);
            }
            $info = openssl_x509_parse($certs['cert']) ?: [];
            $s->apple_certificate = base64_encode($p12);
            $s->apple_certificate_password = $password;
            $s->apple_certificate_expires_at = isset($info['validTo_time_t']) ? now()->setTimestamp($info['validTo_time_t']) : null;
            if (! $this->passTypeId && isset($info['subject']['UID'])) {
                $s->apple_pass_type_id = $this->passTypeId = (string) $info['subject']['UID'];
            }
            if (! $this->teamId && isset($info['subject']['OU'])) {
                $s->apple_team_id = $this->teamId = (string) $info['subject']['OU'];
            }
        } elseif ($this->certificatePassword !== '') {
            $s->apple_certificate_password = $this->certificatePassword;
        }

        if ($this->wwdr) {
            $s->apple_wwdr = base64_encode((string) file_get_contents($this->wwdr->getRealPath()));
        } elseif ($this->appleEnabled && blank($s->apple_wwdr)) {
            $s->apple_wwdr = $this->downloadWwdr();
        }

        if ($this->serviceAccount) {
            $json = json_decode((string) file_get_contents($this->serviceAccount->getRealPath()), true);
            if (! is_array($json) || blank($json['client_email'] ?? null) || ! openssl_pkey_get_private((string) ($json['private_key'] ?? ''))) {
                throw ValidationException::withMessages(['serviceAccount' => __('stamps.wallet.invalid_json')]);
            }
            $s->google_service_account = array_intersect_key($json, array_flip(['type', 'project_id', 'private_key_id', 'private_key', 'client_email', 'client_id']));
            $s->google_client_email = $json['client_email'];
        }

        if ($this->appleEnabled && blank($s->apple_certificate)) {
            throw ValidationException::withMessages(['certificate' => __('validation.required', ['attribute' => __('stamps.wallet.certificate')])]);
        }
        if ($this->googleEnabled && blank($s->google_service_account)) {
            throw ValidationException::withMessages(['serviceAccount' => __('validation.required', ['attribute' => __('stamps.wallet.service_account')])]);
        }
        $s->apple_enabled = $this->appleEnabled;
        $s->google_enabled = $this->googleEnabled;
        $s->save();
        activity()->causedBy(auth()->user())->log('platform.wallet.updated');

        $this->reset('certificate', 'wwdr', 'serviceAccount', 'certificatePassword');
        Notification::make()->success()->title(__('stamps.wallet.saved'))->send();
    }

    public function check(string $which): void
    {
        abort_unless(static::canAccess(), 403);
        $s = WalletSettings::current();
        try {
            if ($which === 'apple') {
                $info = app(ApplePasses::class)->inspect();
                if (! $info['matches']) {
                    throw new \RuntimeException(__('stamps.wallet.mismatch', ['uid' => $info['uid']]));
                }
                app(ApplePasses::class)->sign('{}');
            } else {
                app(GoogleWallet::class)->check();
            }
            $s->forceFill(['checked_at' => now(), 'last_error' => null])->save();
            Notification::make()->success()->title(__('stamps.wallet.check_ok'))->send();
        } catch (\Throwable $e) {
            $s->forceFill(['checked_at' => now(), 'last_error' => mb_substr($e->getMessage(), 0, 500)])->save();
            Notification::make()->danger()->title(__('stamps.wallet.check_failed'))->body(mb_substr($e->getMessage(), 0, 300))->persistent()->send();
        }
    }

    protected function downloadWwdr(): ?string
    {
        try {
            $r = Http::timeout(10)->get('https://www.apple.com/certificateauthority/AppleWWDRCAG4.cer');

            return $r->successful() ? base64_encode($r->body()) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    protected function getViewData(): array
    {
        $s = WalletSettings::current();

        return [
            's' => $s,
            'appleLive' => app(ApplePasses::class)->enabled(),
            'googleLive' => app(GoogleWallet::class)->enabled(),
        ];
    }
}
