{{-- Manual payment: how the salon paid, the reference, an optional note. Saved on the payment and the invoice. --}}
<div class="mt-3 space-y-3" wire:key="pay-form">
    @if ($amount)
        <p class="text-sm font-medium text-gray-950 dark:text-white">{{ __('admin.services.pay_amount', ['amount' => money($amount, $tenant->currency)]) }}</p>
    @endif
    <div>
        <p class="text-xs font-medium text-gray-700 dark:text-gray-300">{{ __('admin.services.pay_method') }}</p>
        <div class="mt-1.5 flex flex-wrap gap-1.5" role="radiogroup">
            @foreach ($methods as $method)
                <button type="button" role="radio" aria-checked="{{ $payMethod === $method ? 'true' : 'false' }}" wire:click="$set('payMethod', '{{ $method }}')"
                    @class(['rounded-full border px-3 py-1.5 text-xs font-medium transition',
                        'border-primary-600 bg-primary-600 text-white' => $payMethod === $method,
                        'border-gray-200 bg-white text-gray-700 hover:border-gray-300 dark:border-white/10 dark:bg-white/5 dark:text-gray-200' => $payMethod !== $method])>
                    {{ __('admin.services.methods.'.$method) }}
                </button>
            @endforeach
        </div>
    </div>
    <div>
        <label class="text-xs font-medium text-gray-700 dark:text-gray-300" for="payReference">{{ __('admin.services.pay_reference') }}@if ($payMethod === 'cash') <span class="font-normal text-gray-400">({{ __('admin.services.optional') }})</span>@endif</label>
        <x-filament::input.wrapper class="mt-1" :valid="! $errors->has('payReference')">
            <x-filament::input id="payReference" wire:model="payReference" dir="ltr" maxlength="100" :placeholder="__('admin.services.pay_reference_hint')" />
        </x-filament::input.wrapper>
        @error('payReference')<p class="mt-1 text-xs text-danger-600">{{ $message }}</p>@enderror
    </div>
    <div>
        <label class="text-xs font-medium text-gray-700 dark:text-gray-300" for="payNote">{{ __('admin.services.pay_note') }} <span class="font-normal text-gray-400">({{ __('admin.services.optional') }})</span></label>
        <x-filament::input.wrapper class="mt-1">
            <x-filament::input id="payNote" wire:model="payNote" maxlength="300" :placeholder="__('admin.services.pay_note_hint')" />
        </x-filament::input.wrapper>
        @error('payNote')<p class="mt-1 text-xs text-danger-600">{{ $message }}</p>@enderror
    </div>
    <div class="flex flex-wrap gap-2">
        <x-filament::button size="sm" color="success" icon="heroicon-m-check" wire:click="{{ $action }}" wire:loading.attr="disabled">{{ __('admin.services.confirm_paid') }}</x-filament::button>
        <x-filament::button size="sm" color="gray" wire:click="cancel">{{ __('admin.services.cancel') }}</x-filament::button>
    </div>
</div>
