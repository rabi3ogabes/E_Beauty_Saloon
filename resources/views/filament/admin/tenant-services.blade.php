<div class="space-y-6">
    {{-- Salon summary --}}
    <div class="flex items-start justify-between gap-4 rounded-2xl border border-gray-200 bg-gray-50/60 p-4 dark:border-white/10 dark:bg-white/5">
        <div class="min-w-0">
            <p class="truncate text-base font-semibold text-gray-950 dark:text-white">{{ $tenant->name }}</p>
            <p class="mt-0.5 truncate text-sm text-gray-500">{{ $tenant->primaryDomain?->domain }}</p>
        </div>
        <div class="shrink-0 text-end">
            @if ($subscription)
                <p class="text-sm font-medium text-gray-950 dark:text-white">{{ $subscription->plan?->name }}</p>
                <p class="text-xs text-gray-500">{{ __('admin.services.branches', ['count' => $subscription->branches_count]) }} · {{ $subscription->ends_at?->translatedFormat('j M Y') }}</p>
            @else
                <x-filament::badge color="gray">{{ __('admin.tenant.no_plan') }}</x-filament::badge>
            @endif
        </div>
    </div>

    @unless ($subscription)
        <p class="rounded-xl bg-warning-50 px-4 py-3 text-sm text-warning-700 dark:bg-warning-500/10 dark:text-warning-400">{{ __('admin.services.no_subscription') }}</p>
    @endunless

    {{-- Services --}}
    <div>
        <p class="mb-3 text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __('admin.services.title') }}</p>
        <ul class="divide-y divide-gray-100 overflow-hidden rounded-2xl border border-gray-200 dark:divide-white/5 dark:border-white/10">
            @foreach ($modules as $m)
                @php $on = in_array($m['status'], ['included', 'addon', 'complimentary'], true); @endphp
                <li wire:key="svc-{{ $m['key'] }}" @class(['p-4 transition', 'bg-white dark:bg-transparent' => $on, 'bg-gray-50/70 dark:bg-white/[0.02]' => ! $on])>
                    <div class="flex items-start gap-3">
                        <span @class(['grid size-10 shrink-0 place-items-center rounded-xl', 'bg-primary-50 text-primary-600 dark:bg-primary-500/10 dark:text-primary-400' => $on, 'bg-gray-100 text-gray-400 dark:bg-white/5' => ! $on])>
                            @svg($m['icon'], 'size-5')
                        </span>
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <p class="font-medium text-gray-950 dark:text-white">{{ $m['name'] }}</p>
                                @switch($m['status'])
                                    @case('included') <x-filament::badge color="success" size="sm">{{ __('admin.services.status.included') }}</x-filament::badge> @break
                                    @case('addon') <x-filament::badge color="primary" size="sm">{{ __('admin.services.status.addon') }}</x-filament::badge> @break
                                    @case('complimentary') <x-filament::badge color="info" size="sm">{{ __('admin.services.status.complimentary') }}</x-filament::badge> @break
                                    @case('pending') <x-filament::badge color="warning" size="sm">{{ __('admin.services.status.pending', ['number' => $m['invoice']]) }}</x-filament::badge> @break
                                    @default <x-filament::badge color="gray" size="sm">{{ __('admin.services.status.off') }}</x-filament::badge>
                                @endswitch
                            </div>
                            <p class="mt-1 text-sm text-gray-500">{{ $m['description'] }}</p>
                            @if ($m['paid'])
                                <a href="{{ $m['paid']['url'] }}" class="mt-2 flex items-start gap-2 rounded-lg bg-success-50 px-3 py-2 text-xs text-success-700 transition hover:bg-success-100 dark:bg-success-500/10 dark:text-success-400" data-paid-record="{{ $m['key'] }}">
                                    <x-filament::icon icon="heroicon-m-check-badge" class="mt-px size-4 shrink-0" />
                                    <span class="min-w-0">
                                        <span class="font-medium">{{ __('admin.services.paid_record', ['amount' => $m['paid']['amount'], 'date' => $m['paid']['date']]) }}</span>
                                        <span class="block text-success-700/80 dark:text-success-400/80">
                                            {{ $m['paid']['method'] ? __('admin.services.methods.'.$m['paid']['method']) : '' }}@if ($m['paid']['reference']) · <span dir="ltr">{{ $m['paid']['reference'] }}</span>@endif · <span dir="ltr">{{ $m['paid']['number'] }}</span>@if ($m['paid']['by']) · {{ __('admin.services.recorded_by', ['name' => $m['paid']['by']]) }}@endif
                                        </span>
                                        @if ($m['paid']['note'])<span class="mt-0.5 block italic text-success-700/80 dark:text-success-400/80">“{{ $m['paid']['note'] }}”</span>@endif
                                    </span>
                                </a>
                            @endif
                            @if ($m['monthly'] !== null && $m['status'] !== 'included')
                                <p class="mt-1 text-xs text-gray-400">
                                    <span @class(['line-through' => $m['status'] === 'complimentary'])>{{ __('admin.services.price', ['amount' => money($m['monthly'], $tenant->currency)]) }}@if ($m['perBranch']) · {{ __('admin.services.per_branch') }}@endif</span>
                                    @if ($m['status'] === 'complimentary')<span class="ms-1 font-medium text-info-600 dark:text-info-400">{{ __('admin.services.free') }}</span>@endif
                                </p>
                            @endif
                        </div>
                        @if ($canManage && $subscription)
                            <div class="flex shrink-0 items-center gap-2">
                                @if ($m['status'] === 'off')
                                    <x-filament::button size="sm" icon="heroicon-m-plus" wire:click="ask('{{ $m['key'] }}', 'add')">{{ __('admin.services.add') }}</x-filament::button>
                                @elseif ($m['status'] === 'pending')
                                    <x-filament::button size="sm" color="success" icon="heroicon-m-banknotes" wire:click="ask('{{ $m['key'] }}', 'pay')">{{ __('admin.services.mark_paid') }}</x-filament::button>
                                @elseif (in_array($m['status'], ['addon', 'complimentary'], true))
                                    <x-filament::button size="sm" color="gray" outlined icon="heroicon-m-minus" wire:click="ask('{{ $m['key'] }}', 'remove')">{{ __('admin.services.remove') }}</x-filament::button>
                                @endif
                            </div>
                        @endif
                    </div>

                    {{-- Inline confirmation --}}
                    @if ($confirm && $confirm['key'] === $m['key'])
                        <div class="mt-3 rounded-xl border border-primary-200 bg-primary-50/60 p-3 dark:border-primary-500/20 dark:bg-primary-500/5" wire:key="confirm-{{ $m['key'] }}">
                            @if ($confirm['action'] === 'add')
                                <p @class(['text-sm text-gray-700 dark:text-gray-200', 'hidden' => $paying])>
                                    {{ $preview !== null && $preview > 0
                                        ? __('admin.services.confirm_add_invoice', ['amount' => money($preview, $tenant->currency)])
                                        : __('admin.services.confirm_add_now') }}
                                </p>
                                @if ($paying)
                                    @include('filament.admin.tenant-services-payment', ['action' => "addPaid('".$m['key']."')", 'amount' => $preview])
                                @else
                                    <div class="mt-3 flex flex-wrap gap-2">
                                        <x-filament::button size="sm" wire:click="add('{{ $m['key'] }}')" wire:loading.attr="disabled">
                                            {{ $preview !== null && $preview > 0 ? __('admin.services.add_invoice') : __('admin.services.add') }}
                                        </x-filament::button>
                                        @if ($preview !== null && $preview > 0)
                                            <x-filament::button size="sm" color="success" outlined icon="heroicon-m-banknotes" wire:click="startPaying">{{ __('admin.services.add_paid') }}</x-filament::button>
                                        @endif
                                        <x-filament::button size="sm" color="info" outlined wire:click="add('{{ $m['key'] }}', true)" wire:loading.attr="disabled">{{ __('admin.services.add_free') }}</x-filament::button>
                                        <x-filament::button size="sm" color="gray" wire:click="cancel">{{ __('admin.services.cancel') }}</x-filament::button>
                                    </div>
                                @endif
                            @elseif ($confirm['action'] === 'pay')
                                <p class="text-sm text-gray-700 dark:text-gray-200">{{ __('admin.services.confirm_pay', ['number' => $m['invoice']]) }}</p>
                                @include('filament.admin.tenant-services-payment', ['action' => "markPaid('".$m['key']."')", 'amount' => null])
                            @else
                                <p class="text-sm text-gray-700 dark:text-gray-200">{{ __('admin.services.confirm_remove', ['module' => $m['name']]) }}</p>
                                <div class="mt-3 flex flex-wrap gap-2">
                                    <x-filament::button size="sm" color="danger" wire:click="remove('{{ $m['key'] }}')" wire:loading.attr="disabled">{{ __('admin.services.remove') }}</x-filament::button>
                                    <x-filament::button size="sm" color="gray" wire:click="cancel">{{ __('admin.services.cancel') }}</x-filament::button>
                                </div>
                            @endif
                        </div>
                    @endif

                    {{-- Service settings: stamp cards --}}
                    @if ($m['key'] === 'stamp_cards' && $on)
                        <div class="mt-4 space-y-2 border-t border-gray-100 pt-3 dark:border-white/5">
                            @forelse ($stamp['programs'] as $p)
                                <a href="{{ $p['edit'] }}" class="flex items-center justify-between gap-3 rounded-xl px-3 py-2 text-sm transition hover:bg-gray-50 dark:hover:bg-white/5">
                                    <span class="min-w-0">
                                        <span class="block truncate font-medium text-gray-950 dark:text-white">{{ $p['name'] }}</span>
                                        <span class="text-xs text-gray-500">{{ __('admin.services.stamp_meta', ['stamps' => $p['stamps'], 'cards' => $p['cards']]) }}</span>
                                    </span>
                                    <span class="flex shrink-0 items-center gap-2">
                                        @unless ($p['active'])<x-filament::badge color="gray" size="sm">{{ __('admin.services.paused') }}</x-filament::badge>@endunless
                                        <span class="text-primary-600 dark:text-primary-400">{{ __('admin.services.edit') }} →</span>
                                    </span>
                                </a>
                            @empty
                                <p class="px-3 text-sm text-gray-500">{{ __('admin.services.stamp_empty') }}</p>
                            @endforelse
                            <x-filament::button tag="a" :href="$stamp['create']" size="sm" color="gray" icon="heroicon-m-sparkles" class="w-full">{{ __('admin.services.stamp_create') }}</x-filament::button>
                        </div>
                    @endif
                </li>
            @endforeach
        </ul>
    </div>
</div>
