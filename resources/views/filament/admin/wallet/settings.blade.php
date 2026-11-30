<x-filament-panels::page>
    <form wire:submit="save" class="grid gap-6 lg:grid-cols-2">
        {{-- Apple --}}
        <section class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm dark:border-white/10 dark:bg-gray-900">
            <header class="flex items-start justify-between gap-3">
                <div class="flex items-center gap-3">
                    <span class="grid size-10 place-items-center rounded-xl bg-black text-white"><x-filament::icon icon="heroicon-o-device-phone-mobile" class="size-5" /></span>
                    <div>
                        <h2 class="font-semibold text-gray-950 dark:text-white">{{ __('stamps.wallet.apple') }}</h2>
                        @if ($s->apple_certificate_expires_at)<p class="text-xs text-gray-500">{{ __('stamps.wallet.expires', ['date' => $s->apple_certificate_expires_at->translatedFormat('j M Y')]) }}</p>@endif
                    </div>
                </div>
                <x-filament::badge :color="$appleLive ? 'success' : 'gray'">{{ $appleLive ? __('stamps.wallet.status_on') : ($s->apple_certificate ? __('stamps.wallet.status_off') : __('stamps.wallet.not_configured')) }}</x-filament::badge>
            </header>
            <p class="mt-4 text-sm text-gray-500">{{ __('stamps.wallet.apple_help') }}</p>
            <div class="mt-5 space-y-4">
                <label class="flex items-center gap-3 text-sm font-medium text-gray-950 dark:text-white"><x-filament::input.checkbox wire:model="appleEnabled" /> {{ __('stamps.wallet.apple_enabled') }}</label>
                <div>
                    <label class="text-sm font-medium text-gray-950 dark:text-white" for="passTypeId">{{ __('stamps.wallet.pass_type_id') }}</label>
                    <x-filament::input.wrapper class="mt-1" :valid="! $errors->has('passTypeId')"><x-filament::input id="passTypeId" wire:model="passTypeId" placeholder="pass.qa.athardesign.cards" dir="ltr" /></x-filament::input.wrapper>
                    @error('passTypeId')<p class="mt-1 text-sm text-danger-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="text-sm font-medium text-gray-950 dark:text-white" for="teamId">{{ __('stamps.wallet.team_id') }}</label>
                    <x-filament::input.wrapper class="mt-1" :valid="! $errors->has('teamId')"><x-filament::input id="teamId" wire:model="teamId" placeholder="A1B2C3D4E5" dir="ltr" maxlength="10" /></x-filament::input.wrapper>
                    <p class="mt-1 text-xs text-gray-500">{{ __('stamps.wallet.team_id_help') }}</p>
                    @error('teamId')<p class="mt-1 text-sm text-danger-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="text-sm font-medium text-gray-950 dark:text-white" for="certificate">{{ __('stamps.wallet.certificate') }}</label>
                    <input id="certificate" type="file" wire:model="certificate" accept=".p12,application/x-pkcs12" class="mt-1 block w-full text-sm text-gray-600 file:me-3 file:rounded-lg file:border-0 file:bg-gray-100 file:px-3 file:py-2 file:text-sm file:font-medium dark:text-gray-300 dark:file:bg-white/10" />
                    @if ($s->apple_certificate)<p class="mt-1 text-xs text-gray-500">{{ __('stamps.wallet.certificate_saved') }}</p>@endif
                    @error('certificate')<p class="mt-1 text-sm text-danger-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="text-sm font-medium text-gray-950 dark:text-white" for="certificatePassword">{{ __('stamps.wallet.certificate_password') }}</label>
                    <x-filament::input.wrapper class="mt-1"><x-filament::input id="certificatePassword" type="password" wire:model="certificatePassword" autocomplete="new-password" /></x-filament::input.wrapper>
                    @if ($s->apple_certificate_password)<p class="mt-1 text-xs text-gray-500">{{ __('stamps.wallet.password_saved') }}</p>@endif
                </div>
                <div>
                    <label class="text-sm font-medium text-gray-950 dark:text-white" for="wwdr">{{ __('stamps.wallet.wwdr') }}</label>
                    <input id="wwdr" type="file" wire:model="wwdr" accept=".cer,.pem,.crt" class="mt-1 block w-full text-sm text-gray-600 file:me-3 file:rounded-lg file:border-0 file:bg-gray-100 file:px-3 file:py-2 file:text-sm file:font-medium dark:text-gray-300 dark:file:bg-white/10" />
                    <p class="mt-1 text-xs text-gray-500">{{ __('stamps.wallet.wwdr_help') }}</p>
                </div>
                @if ($s->apple_certificate)
                    <x-filament::button type="button" color="gray" icon="heroicon-m-signal" wire:click="check('apple')" wire:loading.attr="disabled">{{ __('stamps.wallet.check') }}</x-filament::button>
                @endif
            </div>
        </section>

        {{-- Google --}}
        <section class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm dark:border-white/10 dark:bg-gray-900">
            <header class="flex items-start justify-between gap-3">
                <div class="flex items-center gap-3">
                    <span class="grid size-10 place-items-center rounded-xl bg-[#1f1f1f] text-white"><x-filament::icon icon="heroicon-o-wallet" class="size-5" /></span>
                    <h2 class="font-semibold text-gray-950 dark:text-white">{{ __('stamps.wallet.google') }}</h2>
                </div>
                <x-filament::badge :color="$googleLive ? 'success' : 'gray'">{{ $googleLive ? __('stamps.wallet.status_on') : ($s->google_client_email ? __('stamps.wallet.status_off') : __('stamps.wallet.not_configured')) }}</x-filament::badge>
            </header>
            <p class="mt-4 text-sm text-gray-500">{{ __('stamps.wallet.google_help') }}</p>
            <div class="mt-5 space-y-4">
                <label class="flex items-center gap-3 text-sm font-medium text-gray-950 dark:text-white"><x-filament::input.checkbox wire:model="googleEnabled" /> {{ __('stamps.wallet.google_enabled') }}</label>
                <div>
                    <label class="text-sm font-medium text-gray-950 dark:text-white" for="issuerId">{{ __('stamps.wallet.issuer_id') }}</label>
                    <x-filament::input.wrapper class="mt-1" :valid="! $errors->has('issuerId')"><x-filament::input id="issuerId" wire:model="issuerId" placeholder="3388000000012345678" dir="ltr" inputmode="numeric" /></x-filament::input.wrapper>
                    @error('issuerId')<p class="mt-1 text-sm text-danger-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="text-sm font-medium text-gray-950 dark:text-white" for="serviceAccount">{{ __('stamps.wallet.service_account') }}</label>
                    <input id="serviceAccount" type="file" wire:model="serviceAccount" accept=".json,application/json" class="mt-1 block w-full text-sm text-gray-600 file:me-3 file:rounded-lg file:border-0 file:bg-gray-100 file:px-3 file:py-2 file:text-sm file:font-medium dark:text-gray-300 dark:file:bg-white/10" />
                    @if ($s->google_client_email)<p class="mt-1 text-xs text-gray-500" dir="auto">{{ __('stamps.wallet.service_account_saved', ['email' => $s->google_client_email]) }}</p>@endif
                    @error('serviceAccount')<p class="mt-1 text-sm text-danger-600">{{ $message }}</p>@enderror
                </div>
                @if ($s->google_client_email)
                    <x-filament::button type="button" color="gray" icon="heroicon-m-signal" wire:click="check('google')" wire:loading.attr="disabled">{{ __('stamps.wallet.check') }}</x-filament::button>
                @endif
            </div>
        </section>

        <div class="flex flex-wrap items-center gap-4 lg:col-span-2">
            <x-filament::button type="submit" icon="heroicon-m-check" wire:loading.attr="disabled" wire:target="save,certificate,wwdr,serviceAccount">{{ __('stamps.wallet.save') }}</x-filament::button>
            @if ($s->checked_at)
                <p @class(['text-sm', 'text-danger-600' => $s->last_error, 'text-gray-500' => ! $s->last_error])>
                    {{ __('stamps.wallet.last_checked', ['when' => $s->checked_at->diffForHumans()]) }}@if ($s->last_error) · {{ \Illuminate\Support\Str::limit($s->last_error, 160) }}@endif
                </p>
            @endif
        </div>
    </form>
</x-filament-panels::page>
