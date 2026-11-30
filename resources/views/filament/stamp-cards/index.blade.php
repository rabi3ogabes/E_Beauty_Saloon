<x-filament-panels::page>
    {{-- KPIs --}}
    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        @foreach ([
            ['cards', 'heroicon-o-ticket', $kpis['cards']],
            ['stamps', 'heroicon-o-check-badge', $kpis['stamps']],
            ['unlocked', 'heroicon-o-gift', $kpis['unlocked']],
            ['redeemed', 'heroicon-o-sparkles', $kpis['redeemed']],
        ] as [$key, $icon, $value])
            <div class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-gray-900">
                <div class="flex items-center gap-2 text-sm text-gray-500"><x-filament::icon :icon="$icon" class="size-4" />{{ __('stamps.dashboard.kpi_'.$key) }}</div>
                <p class="mt-2 text-3xl font-semibold tabular-nums text-gray-950 dark:text-white">{{ number_format($value) }}</p>
            </div>
        @endforeach
    </div>

    {{-- Cards --}}
    @if ($programs->isEmpty())
        <div class="rounded-2xl border border-dashed border-gray-300 bg-white p-10 text-center dark:border-white/10 dark:bg-gray-900">
            <span class="mx-auto grid size-14 place-items-center rounded-full bg-primary-50 text-primary-600 dark:bg-primary-500/10"><x-filament::icon icon="heroicon-o-ticket" class="size-7" /></span>
            <h2 class="mt-4 text-lg font-semibold text-gray-950 dark:text-white">{{ __('stamps.dashboard.empty_title') }}</h2>
            <p class="mx-auto mt-1 max-w-md text-sm text-gray-500">{{ __('stamps.dashboard.empty_body') }}</p>
            <x-filament::button class="mt-5" tag="a" :href="\App\Filament\Dashboard\Pages\StampCards\StampCardDesigner::getUrl()" icon="heroicon-m-sparkles">{{ __('stamps.dashboard.empty_cta') }}</x-filament::button>
        </div>
    @else
        <div class="grid gap-6 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($programs as $p)
                @php $m = $p['model']; @endphp
                <div wire:key="program-{{ $m->id }}" class="flex flex-col overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm dark:border-white/10 dark:bg-gray-900">
                    <a href="{{ $p['edit'] }}" class="grid place-items-center bg-gray-50 px-6 py-6 transition hover:bg-gray-100 dark:bg-white/5 dark:hover:bg-white/10">
                        <div @class(['w-full max-w-[240px]', 'opacity-60 grayscale' => ! $m->is_active])>{!! $p['card'] !!}</div>
                    </a>
                    <div class="flex flex-1 flex-col gap-3 p-5">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="truncate font-semibold text-gray-950 dark:text-white">{{ $m->getTranslation('name', app()->getLocale(), false) ?: $m->getTranslation('name', 'en', false) }}</p>
                                <p class="mt-0.5 text-sm text-gray-500">{{ __('stamps.dashboard.card_meta', ['stamps' => $m->stamps_required, 'reward' => $m->getTranslation('reward', app()->getLocale(), false) ?: $m->getTranslation('reward', 'en', false)]) }}</p>
                            </div>
                            <x-filament::badge :color="$m->is_active ? 'success' : 'gray'" size="sm" class="shrink-0">{{ $m->is_active ? __('stamps.dashboard.live') : __('stamps.dashboard.paused_badge') }}</x-filament::badge>
                        </div>
                        <p class="text-sm text-gray-600 dark:text-gray-300">{{ trans_choice('stamps.dashboard.clients', $m->cards_count, ['count' => number_format($m->cards_count)]) }}</p>
                        <div class="mt-auto flex flex-wrap gap-2">
                            <x-filament::button size="sm" tag="a" :href="$p['edit']" icon="heroicon-m-pencil-square">{{ __('stamps.dashboard.edit') }}</x-filament::button>
                            <x-filament::button size="sm" color="gray" wire:click="toggle({{ $m->id }})" :icon="$m->is_active ? 'heroicon-m-pause' : 'heroicon-m-play'">{{ $m->is_active ? __('stamps.dashboard.pause') : __('stamps.dashboard.resume') }}</x-filament::button>
                            <x-filament::button size="sm" color="gray" icon="heroicon-m-link" :data-link="$p['join']" :data-copied="__('stamps.dashboard.copied')" x-data x-on:click="navigator.clipboard?.writeText($el.dataset.link); $tooltip($el.dataset.copied, { timeout: 1500 })">{{ __('stamps.dashboard.copy_join') }}</x-filament::button>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    {{-- Recent activity --}}
    <div class="rounded-2xl border border-gray-200 bg-white shadow-sm dark:border-white/10 dark:bg-gray-900">
        <div class="flex items-center justify-between border-b border-gray-100 px-5 py-4 dark:border-white/5">
            <h2 class="font-semibold text-gray-950 dark:text-white">{{ __('stamps.dashboard.recent') }}</h2>
            @if (\App\Filament\Dashboard\Pages\StampCards\StampDesk::canAccess())
                <a href="{{ \App\Filament\Dashboard\Pages\StampCards\StampDesk::getUrl() }}" class="text-sm font-medium text-primary-600 hover:underline dark:text-primary-400">{{ __('stamps.desk.nav') }} →</a>
            @endif
        </div>
        <ul class="divide-y divide-gray-100 dark:divide-white/5">
            @forelse ($recent as $e)
                <li class="flex items-center gap-3 px-5 py-3 text-sm">
                    <span @class(['grid size-8 shrink-0 place-items-center rounded-full',
                        'bg-success-50 text-success-600 dark:bg-success-500/10' => in_array($e->type, ['stamp', 'issue'], true),
                        'bg-primary-50 text-primary-600 dark:bg-primary-500/10' => in_array($e->type, ['reward', 'redeem'], true),
                        'bg-gray-100 text-gray-500 dark:bg-white/5' => in_array($e->type, ['adjust', 'reversal', 'expire'], true)])>
                        <x-filament::icon :icon="match ($e->type) { 'stamp' => 'heroicon-m-check', 'reward' => 'heroicon-m-gift', 'redeem' => 'heroicon-m-sparkles', 'issue' => 'heroicon-m-ticket', default => 'heroicon-m-arrow-uturn-left' }" class="size-4" />
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="font-medium text-gray-950 dark:text-white">{{ $e->card?->client?->name ?? '—' }}</span>
                        <span class="text-gray-500"> · {{ trans_choice('stamps.events.'.$e->type, max(1, abs($e->qty)), ['qty' => abs($e->qty)]) }} · {{ $e->card?->program?->getTranslation('name', app()->getLocale(), false) ?: $e->card?->program?->getTranslation('name', 'en', false) }}</span>
                    </span>
                    <span class="shrink-0 text-xs text-gray-400" title="{{ $e->created_at }}">{{ $e->created_at?->diffForHumans() }}</span>
                </li>
            @empty
                <li class="px-5 py-8 text-center text-sm text-gray-500">{{ __('stamps.dashboard.no_activity') }}</li>
            @endforelse
        </ul>
    </div>
</x-filament-panels::page>
