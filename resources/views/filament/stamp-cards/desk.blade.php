<x-filament-panels::page>
    @vite(['resources/js/qr-scan.js'])
    @php
        $input = 'block w-full rounded-xl border border-gray-300 bg-white px-4 py-3 text-base text-gray-950 shadow-sm outline-none transition focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 dark:border-white/10 dark:bg-white/5 dark:text-white';
    @endphp

    @if ($programs === 0)
        <div class="rounded-xl bg-warning-50 px-4 py-3 text-sm text-warning-700 dark:bg-warning-500/10 dark:text-warning-400">
            {{ __('stamps.desk.no_programs') }}
            @if (\App\Filament\Dashboard\Pages\StampCards\StampCards::canAccess())
                <a href="{{ \App\Filament\Dashboard\Pages\StampCards\StampCardDesigner::getUrl() }}" class="font-medium underline">{{ __('stamps.dashboard.empty_cta') }}</a>
            @endif
        </div>
    @endif

    {{-- Find the client --}}
    <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_320px]"
         x-data="{
            scanning: false, scanner: null, error: '',
            async scan() {
                this.error = '';
                this.scanning = true;
                await this.$nextTick();
                this.scanner = window.luxeQrScanner({ video: this.$refs.video, onResult: (t) => { this.stop(); $wire.lookup(t); }, onError: () => { this.error = @js(__('stamps.desk.camera_error')); this.scanning = false; } });
                await this.scanner.start();
            },
            stop() { this.scanner?.stop(); this.scanning = false; },
         }" x-on:keydown.escape.window="stop()">
        <div class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-gray-900">
            <form wire:submit="lookup($wire.query)" class="flex gap-2">
                <div class="relative flex-1">
                    <x-filament::icon icon="heroicon-m-magnifying-glass" class="pointer-events-none absolute start-4 top-1/2 size-5 -translate-y-1/2 text-gray-400" />
                    <input type="search" class="{{ $input }} ps-11" wire:model.live.debounce.300ms="query" aria-label="{{ __('stamps.desk.search_placeholder') }}" data-desk-search placeholder="{{ __('stamps.desk.search_placeholder') }}" autocomplete="off" autofocus>
                </div>
                <x-filament::button type="button" size="lg" icon="heroicon-m-qr-code" x-on:click="scanning ? stop() : scan()">
                    <span x-text="scanning ? @js(__('stamps.desk.stop_scan')) : @js(__('stamps.desk.scan'))"></span>
                </x-filament::button>
            </form>
            <p class="mt-2 text-xs text-gray-500">{{ __('stamps.desk.search_hint') }}</p>
            <p x-show="error" x-text="error" class="mt-2 text-sm text-danger-600"></p>

            @if ($results->isNotEmpty())
                <ul class="mt-4 divide-y divide-gray-100 overflow-hidden rounded-xl border border-gray-200 dark:divide-white/5 dark:border-white/10">
                    @foreach ($results as $r)
                        <li><button type="button" wire:click="select({{ $r->id }})" class="flex w-full items-center justify-between gap-3 px-4 py-3 text-start transition hover:bg-gray-50 dark:hover:bg-white/5">
                            <span><span class="block font-medium text-gray-950 dark:text-white">{{ $r->name }}</span><span class="text-sm text-gray-500" dir="ltr">{{ $r->phone }}</span></span>
                            <span class="text-xs text-gray-500">{{ trans_choice('stamps.desk.cards_count', $r->stamp_cards_count, ['count' => $r->stamp_cards_count]) }}</span>
                        </button></li>
                    @endforeach
                </ul>
            @elseif (mb_strlen(trim($query)) >= 2 && ! $client)
                <p class="mt-4 text-sm text-gray-500">{{ __('stamps.desk.no_results') }}</p>
            @endif
        </div>

        <div x-show="scanning" x-transition class="relative overflow-hidden rounded-2xl bg-black shadow-sm" style="display:none">
            <video x-ref="video" class="aspect-square w-full object-cover" muted playsinline></video>
            <div class="pointer-events-none absolute inset-8 rounded-2xl border-2 border-white/80 shadow-[0_0_0_999px_rgba(0,0,0,.35)]"></div>
            <p class="absolute inset-x-0 bottom-3 text-center text-xs text-white/90">{{ __('stamps.desk.scan_hint') }}</p>
        </div>
        <div x-show="!scanning" class="hidden rounded-2xl border border-dashed border-gray-300 p-5 text-sm text-gray-500 dark:border-white/10 lg:block">
            <p class="font-medium text-gray-950 dark:text-white">{{ __('stamps.desk.how_title') }}</p>
            <ol class="mt-2 list-decimal space-y-1 ps-5">
                <li>{{ __('stamps.desk.how_1') }}</li><li>{{ __('stamps.desk.how_2') }}</li><li>{{ __('stamps.desk.how_3') }}</li>
            </ol>
        </div>
    </div>

    {{-- The client --}}
    @if ($client)
        <div class="rounded-2xl border border-gray-200 bg-white shadow-sm dark:border-white/10 dark:bg-gray-900">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 px-5 py-4 dark:border-white/5">
                <div class="flex items-center gap-3">
                    <span class="grid size-11 place-items-center rounded-full bg-primary-50 text-base font-semibold text-primary-700 dark:bg-primary-500/10 dark:text-primary-300">{{ mb_strtoupper(mb_substr($client->name, 0, 1)) }}</span>
                    <div><p class="font-semibold text-gray-950 dark:text-white">{{ $client->name }}</p><p class="text-sm text-gray-500" dir="ltr">{{ $client->phone }}</p></div>
                </div>
                <x-filament::button color="gray" size="sm" icon="heroicon-m-x-mark" wire:click="clear">{{ __('stamps.desk.next_client') }}</x-filament::button>
            </div>

            @if ($flash)
                <div @class(['mx-5 mt-5 flex items-center gap-3 rounded-xl px-4 py-3 text-sm font-medium', 'bg-primary-50 text-primary-800 dark:bg-primary-500/10 dark:text-primary-200' => $flash['reward'], 'bg-success-50 text-success-800 dark:bg-success-500/10 dark:text-success-200' => ! $flash['reward']])
                     wire:key="flash-{{ md5(json_encode($flash)) }}" x-data x-init="$el.animate([{ transform: 'scale(.96)', opacity: 0 }, { transform: 'scale(1)', opacity: 1 }], { duration: 260, easing: 'cubic-bezier(.2,.8,.2,1)' })">
                    <x-filament::icon :icon="$flash['reward'] ? 'heroicon-s-gift' : 'heroicon-s-check-circle'" class="size-5 shrink-0" />{{ $flash['title'] }}
                </div>
            @endif

            <div class="grid gap-6 p-5 md:grid-cols-2 2xl:grid-cols-3">
                @foreach ($cards as $c)
                    @php $card = $c['model']; @endphp
                    <div wire:key="card-{{ $card->id }}" class="flex flex-col gap-4 rounded-2xl border border-gray-100 bg-gray-50/60 p-4 dark:border-white/5 dark:bg-white/[0.02]">
                        <div class="mx-auto w-full max-w-[250px]">{!! $c['html'] !!}</div>

                        @if (! $card->program->is_active)
                            <p class="text-center text-xs text-gray-500">{{ __('stamps.desk.program_paused') }}</p>
                        @elseif ($confirmCard === $card->id)
                            <div class="rounded-xl bg-warning-50 p-3 text-sm text-warning-800 dark:bg-warning-500/10 dark:text-warning-300">
                                {{ __('stamps.desk.double_check') }}
                                <div class="mt-2 flex gap-2">
                                    <x-filament::button size="sm" color="warning" wire:click="stamp({{ $card->id }}, true)">{{ __('stamps.desk.stamp_anyway') }}</x-filament::button>
                                    <x-filament::button size="sm" color="gray" wire:click="$set('confirmCard', null)">{{ __('stamps.desk.cancel') }}</x-filament::button>
                                </div>
                            </div>
                        @else
                            <div class="flex items-center gap-2">
                                <div class="flex items-center rounded-xl border border-gray-300 bg-white dark:border-white/10 dark:bg-white/5">
                                    <button type="button" class="px-3 py-2 text-lg text-gray-500" wire:click="$set('qty.{{ $card->id }}', {{ max(1, ($qty[$card->id] ?? 1) - 1) }})" aria-label="−">−</button>
                                    <span class="w-6 text-center font-semibold tabular-nums">{{ $qty[$card->id] ?? 1 }}</span>
                                    <button type="button" class="px-3 py-2 text-lg text-gray-500" wire:click="$set('qty.{{ $card->id }}', {{ min(\App\Domain\StampCards\Actions\StampLedger::MAX_PER_EVENT, ($qty[$card->id] ?? 1) + 1) }})" aria-label="+">+</button>
                                </div>
                                <x-filament::button class="flex-1" size="lg" icon="heroicon-m-check-badge" wire:click="stamp({{ $card->id }})" wire:loading.attr="disabled" wire:target="stamp">{{ __('stamps.desk.add_stamp') }}</x-filament::button>
                            </div>
                        @endif

                        @foreach ($c['rewards'] as $reward)
                            <div class="flex items-center justify-between gap-3 rounded-xl bg-primary-50 px-3 py-2.5 dark:bg-primary-500/10">
                                <span class="min-w-0 text-sm"><span class="font-semibold text-primary-800 dark:text-primary-200">✦ {{ $reward->getTranslation('label', app()->getLocale(), false) ?: $reward->getTranslation('label', 'en', false) }}</span>
                                    @if ($reward->expires_at)<span class="block text-xs text-primary-700/80 dark:text-primary-300/80">{{ __('stamps.desk.valid_until', ['date' => $reward->expires_at->translatedFormat('j M Y')]) }}</span>@endif</span>
                                <x-filament::button size="sm" wire:click="redeem({{ $reward->id }})" wire:confirm="{{ __('stamps.desk.redeem_confirm') }}">{{ __('stamps.desk.redeem') }}</x-filament::button>
                            </div>
                        @endforeach

                        <div class="flex flex-wrap gap-2">
                            <x-filament::button size="xs" color="gray" icon="heroicon-m-paper-airplane" wire:click="sendLink({{ $card->id }})">{{ __('stamps.desk.send_link') }}</x-filament::button>
                            <x-filament::button size="xs" color="gray" icon="heroicon-m-adjustments-horizontal" wire:click="startAdjust({{ $card->id }})">{{ __('stamps.desk.adjust') }}</x-filament::button>
                            <x-filament::button size="xs" color="gray" icon="heroicon-m-arrow-top-right-on-square" tag="a" :href="$card->url()" target="_blank">{{ __('stamps.desk.open_card') }}</x-filament::button>
                        </div>

                        @if ($adjusting === $card->id)
                            <form wire:submit="adjust" class="space-y-2 rounded-xl border border-gray-200 bg-white p-3 dark:border-white/10 dark:bg-gray-900">
                                <div class="flex gap-2">
                                    <select class="rounded-lg border border-gray-300 bg-white px-2 py-1.5 text-sm dark:border-white/10 dark:bg-white/5" wire:model="adjustDelta">
                                        @foreach ([-3, -2, -1, 1, 2, 3] as $d)<option value="{{ $d }}">{{ $d > 0 ? '+'.$d : $d }}</option>@endforeach
                                    </select>
                                    <input type="text" class="min-w-0 flex-1 rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-sm dark:border-white/10 dark:bg-white/5" wire:model="adjustNote" placeholder="{{ __('stamps.desk.adjust_reason') }}" maxlength="190" required>
                                </div>
                                @error('adjustNote')<p class="text-xs text-danger-600">{{ $message }}</p>@enderror
                                <div class="flex gap-2"><x-filament::button size="xs" type="submit">{{ __('stamps.desk.save_adjust') }}</x-filament::button><x-filament::button size="xs" color="gray" wire:click="$set('adjusting', null)">{{ __('stamps.desk.cancel') }}</x-filament::button></div>
                            </form>
                        @endif

                        @if ($c['history']->isNotEmpty())
                            <details class="text-xs text-gray-500">
                                <summary class="cursor-pointer select-none">{{ __('stamps.desk.history') }}</summary>
                                <ul class="mt-2 space-y-1">
                                    @foreach ($c['history'] as $e)
                                        <li class="flex justify-between gap-2"><span>{{ trans_choice('stamps.events.'.$e->type, max(1, abs($e->qty)), ['qty' => abs($e->qty)]) }}@if ($e->note) · {{ $e->note }}@endif @if ($e->user) · {{ $e->user->name }}@endif</span><span class="shrink-0">{{ $e->created_at?->diffForHumans(short: true) }}</span></li>
                                    @endforeach
                                </ul>
                            </details>
                        @endif
                    </div>
                @endforeach

                @foreach ($missing as $p)
                    <div wire:key="issue-{{ $p->id }}" class="flex flex-col items-center justify-center gap-3 rounded-2xl border border-dashed border-gray-300 p-6 text-center dark:border-white/10">
                        <x-filament::icon icon="heroicon-o-ticket" class="size-8 text-gray-400" />
                        <p class="text-sm font-medium text-gray-950 dark:text-white">{{ $p->getTranslation('name', app()->getLocale(), false) ?: $p->getTranslation('name', 'en', false) }}</p>
                        <p class="text-xs text-gray-500">{{ __('stamps.dashboard.card_meta', ['stamps' => $p->stamps_required, 'reward' => $p->getTranslation('reward', app()->getLocale(), false) ?: $p->getTranslation('reward', 'en', false)]) }}</p>
                        <x-filament::button size="sm" icon="heroicon-m-plus" wire:click="issue({{ $p->id }})">{{ __('stamps.desk.issue') }}</x-filament::button>
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</x-filament-panels::page>
