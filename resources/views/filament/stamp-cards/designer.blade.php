@php
    $input = 'block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-950 shadow-sm outline-none transition focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 dark:border-white/10 dark:bg-white/5 dark:text-white';
    $label = 'mb-1.5 block text-sm font-medium text-gray-950 dark:text-white';
    $hint = 'mt-1 text-xs text-gray-500';
    $section = 'rounded-2xl border border-gray-200 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-gray-900 sm:p-6';
    $choice = 'flex flex-col items-center gap-2 rounded-xl border p-3 text-center text-xs font-medium transition';
    $choiceOn = 'border-primary-600 bg-primary-50 text-primary-700 ring-1 ring-primary-600 dark:bg-primary-500/10 dark:text-primary-300';
    $choiceOff = 'border-gray-200 text-gray-600 hover:border-gray-300 hover:bg-gray-50 dark:border-white/10 dark:text-gray-300 dark:hover:bg-white/5';
    $tabs = ['card' => __('stamps.designer.tab_card'), 'design' => __('stamps.designer.tab_design'), 'rules' => __('stamps.designer.tab_rules')];
@endphp
<div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_400px]" x-data>
    {{-- ── Form ─────────────────────────────────────────────────────────── --}}
    <div class="min-w-0 space-y-6">
        <nav class="flex gap-1 rounded-xl bg-gray-100 p-1 dark:bg-white/5" role="tablist">
            @foreach ($tabs as $key => $text)
                <button type="button" role="tab" wire:click="$set('tab', '{{ $key }}')" aria-selected="{{ $tab === $key ? 'true' : 'false' }}"
                        @class(['flex-1 rounded-lg px-4 py-2 text-sm font-medium transition', 'bg-white text-gray-950 shadow-sm dark:bg-gray-800 dark:text-white' => $tab === $key, 'text-gray-500 hover:text-gray-900 dark:hover:text-white' => $tab !== $key])>{{ $text }}</button>
            @endforeach
        </nav>

        {{-- Card --}}
        <div @class(['space-y-6', 'hidden' => $tab !== 'card'])>
            <section class="{{ $section }}">
                <h3 class="text-base font-semibold text-gray-950 dark:text-white">{{ __('stamps.designer.card_title') }}</h3>
                <p class="{{ $hint }}">{{ __('stamps.designer.card_hint') }}</p>
                <div class="mt-5 grid gap-4 sm:grid-cols-2">
                    <label class="block"><span class="{{ $label }}">{{ __('stamps.designer.name') }} · EN</span>
                        <input type="text" class="{{ $input }}" wire:model.live.debounce.300ms="state.name_en" maxlength="60" placeholder="Nails card">
                        @error('state.name_en')<span class="mt-1 block text-xs text-danger-600">{{ $message }}</span>@enderror</label>
                    <label class="block"><span class="{{ $label }}">{{ __('stamps.designer.name') }} · عربي</span>
                        <input type="text" dir="rtl" class="{{ $input }}" wire:model.live.debounce.300ms="state.name_ar" maxlength="60" placeholder="بطاقة الأظافر"></label>
                    <label class="block"><span class="{{ $label }}">{{ __('stamps.designer.reward') }} · EN</span>
                        <input type="text" class="{{ $input }}" wire:model.live.debounce.300ms="state.reward_en" maxlength="80" placeholder="Free classic manicure">
                        @error('state.reward_en')<span class="mt-1 block text-xs text-danger-600">{{ $message }}</span>@enderror</label>
                    <label class="block"><span class="{{ $label }}">{{ __('stamps.designer.reward') }} · عربي</span>
                        <input type="text" dir="rtl" class="{{ $input }}" wire:model.live.debounce.300ms="state.reward_ar" maxlength="80" placeholder="مانيكير كلاسيك مجاني"></label>
                </div>
                <div class="mt-6">
                    <div class="flex items-center justify-between"><span class="{{ $label }}">{{ __('stamps.designer.stamps_required') }}</span>
                        <span class="rounded-full bg-gray-100 px-2.5 py-0.5 text-sm font-semibold tabular-nums text-gray-950 dark:bg-white/10 dark:text-white">{{ $required }}</span></div>
                    <input type="range" min="{{ \App\Domain\StampCards\Models\StampProgram::MIN_STAMPS }}" max="{{ \App\Domain\StampCards\Models\StampProgram::MAX_STAMPS }}" step="1" class="w-full accent-primary-600" wire:model.live="state.stamps_required">
                    <p class="{{ $hint }}">{{ __('stamps.designer.stamps_hint') }}</p>
                </div>
            </section>

            <section class="{{ $section }}">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h3 class="text-base font-semibold text-gray-950 dark:text-white">{{ __('stamps.designer.milestones') }}</h3>
                        <p class="{{ $hint }}">{{ __('stamps.designer.milestones_hint') }}</p>
                    </div>
                    <x-filament::button size="sm" color="gray" icon="heroicon-m-plus" wire:click="addMilestone" :disabled="count($state['milestones']) >= 4">{{ __('stamps.designer.add_milestone') }}</x-filament::button>
                </div>
                <div class="mt-4 space-y-3">
                    @forelse ($state['milestones'] as $i => $m)
                        <div wire:key="ms-{{ $i }}" class="grid items-end gap-3 rounded-xl bg-gray-50 p-3 dark:bg-white/5 sm:grid-cols-[110px_1fr_1fr_auto]">
                            <label class="block"><span class="{{ $label }}">{{ __('stamps.designer.milestone_at') }}</span>
                                <select class="{{ $input }}" wire:model.live="state.milestones.{{ $i }}.at">
                                    @for ($n = 1; $n < $required; $n++)<option value="{{ $n }}">{{ __('stamps.designer.stamp_n', ['n' => $n]) }}</option>@endfor
                                </select></label>
                            <label class="block"><span class="{{ $label }}">EN</span><input type="text" class="{{ $input }}" maxlength="24" wire:model.live.debounce.300ms="state.milestones.{{ $i }}.en" placeholder="50% off"></label>
                            <label class="block"><span class="{{ $label }}">عربي</span><input type="text" dir="rtl" class="{{ $input }}" maxlength="24" wire:model.live.debounce.300ms="state.milestones.{{ $i }}.ar" placeholder="خصم ٥٠٪"></label>
                            <x-filament::icon-button icon="heroicon-m-trash" color="gray" wire:click="removeMilestone({{ $i }})" :label="__('stamps.designer.remove')" />
                        </div>
                    @empty
                        <p class="rounded-xl border border-dashed border-gray-200 px-4 py-3 text-sm text-gray-500 dark:border-white/10">{{ __('stamps.designer.milestones_empty') }}</p>
                    @endforelse
                    @error('state.milestones.*.at')<span class="block text-xs text-danger-600">{{ $message }}</span>@enderror
                </div>
            </section>

            <section class="{{ $section }}">
                <h3 class="text-base font-semibold text-gray-950 dark:text-white">{{ __('stamps.designer.terms') }}</h3>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <textarea rows="3" class="{{ $input }}" maxlength="500" wire:model.live.debounce.500ms="state.terms_en" placeholder="{{ __('stamps.designer.terms_placeholder') }}"></textarea>
                    <textarea rows="3" dir="rtl" class="{{ $input }}" maxlength="500" wire:model.live.debounce.500ms="state.terms_ar" placeholder="مثال: لا يُجمع مع العروض الأخرى."></textarea>
                </div>
            </section>
        </div>

        {{-- Design --}}
        <div @class(['space-y-6', 'hidden' => $tab !== 'design'])>
            <section class="{{ $section }}">
                <h3 class="text-base font-semibold text-gray-950 dark:text-white">{{ __('stamps.designer.presets') }}</h3>
                <p class="{{ $hint }}">{{ __('stamps.designer.presets_hint') }}</p>
                <div class="mt-4 grid grid-cols-3 gap-3 sm:grid-cols-6">
                    @foreach ($presets as $key => $p)
                        <button type="button" wire:click="applyPreset('{{ $key }}')" class="group flex flex-col items-center gap-2" aria-label="{{ __('stamps.designer.preset_'.$key) }}">
                            <span class="grid aspect-[3/4] w-full place-items-center rounded-xl shadow-sm ring-1 ring-black/5 transition group-hover:-translate-y-0.5 group-hover:shadow-md" style="background: {{ $p['background'] }}; color: {{ $p['stamp'] }}">
                                {!! \App\Domain\StampCards\Support\StampIcons::svg($p['icon'], 'size-8') !!}
                            </span>
                            <span class="text-xs text-gray-600 dark:text-gray-300">{{ __('stamps.designer.preset_'.$key) }}</span>
                        </button>
                    @endforeach
                </div>
            </section>

            <section class="{{ $section }}">
                <h3 class="text-base font-semibold text-gray-950 dark:text-white">{{ __('stamps.designer.icon') }}</h3>
                <p class="{{ $hint }}">{{ __('stamps.designer.icon_hint') }}</p>
                <div class="mt-4 grid grid-cols-5 gap-2 sm:grid-cols-9">
                    @foreach ($icons as $key => $icon)
                        <button type="button" wire:click="$set('design.icon', '{{ $key }}'); $set('design.image', null)" title="{{ $icon[app()->getLocale() === 'ar' ? 'ar' : 'en'] }}"
                                @class(['grid aspect-square place-items-center rounded-xl border transition', $choiceOn => $design['icon'] === $key && ! $design['image'], $choiceOff => $design['icon'] !== $key || $design['image']])>
                            {!! \App\Domain\StampCards\Support\StampIcons::svg($key, 'size-7') !!}
                        </button>
                    @endforeach
                </div>
                <div class="mt-4 flex flex-wrap items-center gap-3">
                    <label class="inline-flex cursor-pointer items-center gap-2 rounded-lg border border-dashed border-gray-300 px-4 py-2 text-sm text-gray-700 transition hover:border-primary-500 hover:text-primary-600 dark:border-white/20 dark:text-gray-200">
                        <x-filament::icon icon="heroicon-m-arrow-up-tray" class="size-4" />{{ __('stamps.designer.upload_icon') }}
                        <input type="file" accept="image/png,image/jpeg,image/webp" class="sr-only" wire:model="uploadImage">
                    </label>
                    <span wire:loading wire:target="uploadImage" class="text-xs text-gray-500">{{ __('stamps.designer.uploading') }}</span>
                    @if ($design['image'])
                        <span class="inline-flex items-center gap-2 rounded-lg bg-gray-50 px-2 py-1 text-xs dark:bg-white/5">
                            <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($design['image']) }}" alt="" class="size-8 rounded object-cover">
                            {{ __('stamps.designer.custom_icon') }}
                            <button type="button" class="text-danger-600" wire:click="clearImage('image')">{{ __('stamps.designer.remove') }}</button>
                        </span>
                    @endif
                    @error('uploadImage')<span class="text-xs text-danger-600">{{ $message }}</span>@enderror
                </div>
                <p class="{{ $hint }}">{{ __('stamps.designer.upload_hint') }}</p>
            </section>

            <section class="{{ $section }}">
                <div class="grid gap-6 lg:grid-cols-2">
                    <div>
                        <h3 class="text-base font-semibold text-gray-950 dark:text-white">{{ __('stamps.designer.frame') }}</h3>
                        <div class="mt-3 grid grid-cols-4 gap-2">
                            @foreach (['none', 'circle', 'oval', 'square'] as $f)
                                <button type="button" wire:click="$set('design.frame', '{{ $f }}')" @class([$choice, $choiceOn => $design['frame'] === $f, $choiceOff => $design['frame'] !== $f])>
                                    <span @class(['grid h-10 w-8 place-items-center border-[1.5px] border-current', 'rounded-full !w-10' => $f === 'circle', 'rounded-full' => $f === 'oval', 'rounded-md !w-10' => $f === 'square', 'border-dashed opacity-40 !w-10 rounded-full' => $f === 'none'])></span>
                                    {{ __('stamps.designer.frame_'.$f) }}
                                </button>
                            @endforeach
                        </div>
                    </div>
                    <div>
                        <h3 class="text-base font-semibold text-gray-950 dark:text-white">{{ __('stamps.designer.layout') }}</h3>
                        <div class="mt-3 grid grid-cols-5 gap-2">
                            @foreach (\App\Domain\StampCards\Support\CardDesign::LAYOUTS as $l)
                                @php $rowsPreview = \App\Domain\StampCards\Support\CardDesign::rows($l, $required); @endphp
                                <button type="button" wire:click="$set('design.layout', '{{ $l }}')" @class([$choice, '!px-1.5', $choiceOn => $design['layout'] === $l, $choiceOff => $design['layout'] !== $l])>
                                    <span class="flex h-10 flex-col justify-center gap-0.5">
                                        @foreach (array_slice($rowsPreview, 0, 4) as $r)
                                            <span class="flex justify-center gap-0.5">@foreach ($r as $_)<i class="block size-1 rounded-full bg-current"></i>@endforeach</span>
                                        @endforeach
                                    </span>
                                    <span class="leading-tight">{{ __('stamps.designer.layout_'.$l) }}</span>
                                </button>
                            @endforeach
                        </div>
                    </div>
                </div>

                <h3 class="mt-6 text-base font-semibold text-gray-950 dark:text-white">{{ __('stamps.designer.empty_style') }}</h3>
                <p class="{{ $hint }}">{{ __('stamps.designer.empty_hint') }}</p>
                <div class="mt-3 grid grid-cols-5 gap-2">
                    @foreach (\App\Domain\StampCards\Support\CardDesign::EMPTY_STYLES as $e)
                        <button type="button" wire:click="$set('design.empty_style', '{{ $e }}')" @class([$choice, $choiceOn => $design['empty_style'] === $e, $choiceOff => $design['empty_style'] !== $e])>
                            <span class="grid size-9 place-items-center rounded-full {{ match ($e) { 'outline' => 'border-[1.5px] border-current', 'solid' => 'bg-current', default => '' } }}">
                                @if (in_array($e, ['faded', 'tinted', 'icon'], true))
                                    <span @class(['opacity-25' => $e === 'faded', 'text-gray-500' => $e === 'tinted'])>{!! \App\Domain\StampCards\Support\StampIcons::svg($e === 'icon' ? ($design['empty_icon'] ?? 'heart') : $design['icon'], 'size-7') !!}</span>
                                @endif
                            </span>
                            {{ __('stamps.designer.empty_'.$e) }}
                        </button>
                    @endforeach
                </div>
                @if ($design['empty_style'] === 'icon')
                    <div class="mt-4 rounded-xl bg-gray-50 p-3 dark:bg-white/5">
                        <p class="text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('stamps.designer.empty_icon') }}</p>
                        <div class="mt-2 grid grid-cols-6 gap-2 sm:grid-cols-9">
                            @foreach ($icons as $key => $icon)
                                <button type="button" wire:click="$set('design.empty_icon', '{{ $key }}'); $set('design.empty_image', null)"
                                        @class(['grid aspect-square place-items-center rounded-lg border bg-white transition dark:bg-transparent', $choiceOn => $design['empty_icon'] === $key && ! $design['empty_image'], $choiceOff => $design['empty_icon'] !== $key || $design['empty_image']])>
                                    {!! \App\Domain\StampCards\Support\StampIcons::svg($key, 'size-6') !!}
                                </button>
                            @endforeach
                        </div>
                        <label class="mt-3 inline-flex cursor-pointer items-center gap-2 rounded-lg border border-dashed border-gray-300 px-3 py-1.5 text-xs text-gray-700 dark:border-white/20 dark:text-gray-200">
                            <x-filament::icon icon="heroicon-m-arrow-up-tray" class="size-4" />{{ __('stamps.designer.upload_empty') }}
                            <input type="file" accept="image/png,image/jpeg,image/webp" class="sr-only" wire:model="uploadEmpty">
                        </label>
                        @if ($design['empty_image'])<button type="button" class="ms-2 text-xs text-danger-600" wire:click="clearImage('empty_image')">{{ __('stamps.designer.remove') }}</button>@endif
                        @error('uploadEmpty')<span class="block text-xs text-danger-600">{{ $message }}</span>@enderror
                    </div>
                @endif
            </section>

            <section class="{{ $section }}">
                <h3 class="text-base font-semibold text-gray-950 dark:text-white">{{ __('stamps.designer.colours') }}</h3>
                <div class="mt-4 grid grid-cols-2 gap-4 sm:grid-cols-5">
                    @foreach (['background', 'text', 'accent', 'stamp', 'empty'] as $c)
                        <label class="block">
                            <span class="{{ $label }}">{{ __('stamps.designer.colour_'.$c) }}</span>
                            <span class="flex items-center gap-2 rounded-lg border border-gray-300 bg-white p-1.5 dark:border-white/10 dark:bg-white/5">
                                <input type="color" class="size-8 shrink-0 cursor-pointer rounded-md border-0 bg-transparent p-0" wire:model.live.debounce.150ms="design.{{ $c }}">
                                <input type="text" class="w-full min-w-0 bg-transparent text-xs uppercase tabular-nums text-gray-700 outline-none dark:text-gray-200" maxlength="7" wire:model.live.debounce.500ms="design.{{ $c }}" dir="ltr">
                            </span>
                        </label>
                    @endforeach
                </div>
            </section>

            <section class="{{ $section }}">
                <h3 class="text-base font-semibold text-gray-950 dark:text-white">{{ __('stamps.designer.brand') }}</h3>
                <p class="{{ $hint }}">{{ $salonLogo ? __('stamps.designer.brand_hint_logo') : __('stamps.designer.brand_hint_wordmark') }}</p>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <div>
                        <span class="{{ $label }}">{{ __('stamps.designer.logo') }}</span>
                        <div class="flex items-center gap-3">
                            <label class="inline-flex cursor-pointer items-center gap-2 rounded-lg border border-dashed border-gray-300 px-4 py-2 text-sm text-gray-700 transition hover:border-primary-500 dark:border-white/20 dark:text-gray-200">
                                <x-filament::icon icon="heroicon-m-arrow-up-tray" class="size-4" />{{ __('stamps.designer.upload_logo') }}
                                <input type="file" accept="image/png,image/jpeg,image/webp" class="sr-only" wire:model="uploadLogo">
                            </label>
                            @if ($design['logo'])<button type="button" class="text-xs text-danger-600" wire:click="clearImage('logo')">{{ __('stamps.designer.remove') }}</button>@endif
                        </div>
                        @error('uploadLogo')<span class="mt-1 block text-xs text-danger-600">{{ $message }}</span>@enderror
                    </div>
                    <label class="block"><span class="{{ $label }}">{{ __('stamps.designer.wordmark') }}</span>
                        <input type="text" class="{{ $input }}" maxlength="28" wire:model.live.debounce.300ms="design.wordmark" placeholder="{{ $tenant?->name }}"></label>
                    <div>
                        <span class="{{ $label }}">{{ __('stamps.designer.font') }}</span>
                        <div class="grid grid-cols-2 gap-2">
                            <button type="button" wire:click="$set('design.font', 'serif')" @class([$choice, '!flex-row justify-center', $choiceOn => $design['font'] === 'serif', $choiceOff => $design['font'] !== 'serif'])><span style="font-family: 'Playfair Display', Georgia, serif" class="text-base">Aa</span> {{ __('stamps.designer.font_serif') }}</button>
                            <button type="button" wire:click="$set('design.font', 'sans')" @class([$choice, '!flex-row justify-center', $choiceOn => $design['font'] === 'sans', $choiceOff => $design['font'] !== 'sans'])><span class="text-base font-semibold">Aa</span> {{ __('stamps.designer.font_sans') }}</button>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <label class="block"><span class="{{ $label }}">{{ __('stamps.designer.label_stamps') }}</span>
                            <input type="text" class="{{ $input }}" maxlength="24" wire:model.live.debounce.300ms="design.label_stamps.en"></label>
                        <label class="block"><span class="{{ $label }}">عربي</span>
                            <input type="text" dir="rtl" class="{{ $input }}" maxlength="24" wire:model.live.debounce.300ms="design.label_stamps.ar"></label>
                        <label class="block"><span class="{{ $label }}">{{ __('stamps.designer.label_name') }}</span>
                            <input type="text" class="{{ $input }}" maxlength="24" wire:model.live.debounce.300ms="design.label_name.en"></label>
                        <label class="block"><span class="{{ $label }}">عربي</span>
                            <input type="text" dir="rtl" class="{{ $input }}" maxlength="24" wire:model.live.debounce.300ms="design.label_name.ar"></label>
                    </div>
                </div>
                <div class="mt-5 flex flex-wrap gap-6">
                    <label class="inline-flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200"><input type="checkbox" class="rounded border-gray-300 text-primary-600" wire:model.live="design.show_reward"> {{ __('stamps.designer.show_reward') }}</label>
                    <label class="inline-flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200"><input type="checkbox" class="rounded border-gray-300 text-primary-600" wire:model.live="design.show_code"> {{ __('stamps.designer.show_code') }}</label>
                </div>
            </section>
        </div>

        {{-- Rules --}}
        <div @class(['space-y-6', 'hidden' => $tab !== 'rules'])>
            <section class="{{ $section }}">
                <h3 class="text-base font-semibold text-gray-950 dark:text-white">{{ __('stamps.designer.earn') }}</h3>
                <p class="{{ $hint }}">{{ __('stamps.designer.earn_hint') }}</p>
                <div class="mt-4 grid gap-2 sm:grid-cols-3">
                    @foreach (['any_visit', 'services', 'categories'] as $e)
                        <button type="button" wire:click="$set('state.earn_on', '{{ $e }}')" @class(['rounded-xl border p-4 text-start transition', $choiceOn => $state['earn_on'] === $e, $choiceOff => $state['earn_on'] !== $e])>
                            <span class="block text-sm font-semibold">{{ __('stamps.designer.earn_'.$e) }}</span>
                            <span class="mt-1 block text-xs opacity-75">{{ __('stamps.designer.earn_'.$e.'_hint') }}</span>
                        </button>
                    @endforeach
                </div>
                @if ($state['earn_on'] === 'services')
                    <div class="mt-4 max-h-64 overflow-y-auto rounded-xl border border-gray-200 p-2 dark:border-white/10" x-data="{ q: '' }">
                        <input type="search" x-model="q" class="{{ $input }} mb-2" placeholder="{{ __('stamps.designer.search_services') }}">
                        @forelse ($services as $id => $name)
                            <label class="flex items-center gap-2 rounded-lg px-2 py-1.5 text-sm hover:bg-gray-50 dark:hover:bg-white/5" x-show="!q || @js(mb_strtolower($name)).includes(q.toLowerCase())">
                                <input type="checkbox" value="{{ $id }}" class="rounded border-gray-300 text-primary-600" wire:model.live="state.service_ids"> {{ $name }}
                            </label>
                        @empty
                            <p class="px-2 py-1.5 text-sm text-gray-500">{{ __('stamps.designer.no_services') }}</p>
                        @endforelse
                    </div>
                    @error('state.service_ids')<span class="mt-1 block text-xs text-danger-600">{{ $message }}</span>@enderror
                @elseif ($state['earn_on'] === 'categories')
                    <div class="mt-4 grid gap-1 rounded-xl border border-gray-200 p-2 sm:grid-cols-2 dark:border-white/10">
                        @foreach ($categories as $id => $name)
                            <label class="flex items-center gap-2 rounded-lg px-2 py-1.5 text-sm hover:bg-gray-50 dark:hover:bg-white/5">
                                <input type="checkbox" value="{{ $id }}" class="rounded border-gray-300 text-primary-600" wire:model.live="state.category_ids"> {{ $name }}
                            </label>
                        @endforeach
                    </div>
                    @error('state.category_ids')<span class="mt-1 block text-xs text-danger-600">{{ $message }}</span>@enderror
                @endif

                <div class="mt-6 grid gap-4 sm:grid-cols-2">
                    <div>
                        <span class="{{ $label }}">{{ __('stamps.designer.earn_mode') }}</span>
                        <div class="grid grid-cols-2 gap-2">
                            @foreach (['per_visit', 'per_service'] as $mode)
                                <button type="button" wire:click="$set('state.earn_mode', '{{ $mode }}')" @class([$choice, $choiceOn => $state['earn_mode'] === $mode, $choiceOff => $state['earn_mode'] !== $mode])>{{ __('stamps.designer.mode_'.$mode) }}</button>
                            @endforeach
                        </div>
                    </div>
                    <label class="block"><span class="{{ $label }}">{{ __('stamps.designer.min_spend') }}</span>
                        <span class="flex items-center rounded-lg border border-gray-300 bg-white pe-3 dark:border-white/10 dark:bg-white/5">
                            <input type="number" min="0" step="1" class="w-full bg-transparent px-3 py-2 text-sm outline-none dark:text-white" wire:model.live.debounce.400ms="state.min_spend">
                            <span class="text-xs text-gray-500">{{ $tenant?->currency }}</span>
                        </span>
                        <span class="{{ $hint }}">{{ __('stamps.designer.min_spend_hint') }}</span>
                        @error('state.min_spend')<span class="mt-1 block text-xs text-danger-600">{{ $message }}</span>@enderror</label>
                </div>
            </section>

            <section class="{{ $section }}">
                <h3 class="text-base font-semibold text-gray-950 dark:text-white">{{ __('stamps.designer.validity') }}</h3>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <label class="block"><span class="{{ $label }}">{{ __('stamps.designer.stamp_validity') }}</span>
                        <input type="number" min="7" max="3650" class="{{ $input }}" wire:model.live.debounce.400ms="state.stamp_validity_days" placeholder="{{ __('stamps.designer.never') }}">
                        <span class="{{ $hint }}">{{ __('stamps.designer.stamp_validity_hint') }}</span>
                        @error('state.stamp_validity_days')<span class="mt-1 block text-xs text-danger-600">{{ $message }}</span>@enderror</label>
                    <label class="block"><span class="{{ $label }}">{{ __('stamps.designer.reward_validity') }}</span>
                        <input type="number" min="1" max="3650" class="{{ $input }}" wire:model.live.debounce.400ms="state.reward_validity_days" placeholder="{{ __('stamps.designer.never') }}">
                        <span class="{{ $hint }}">{{ __('stamps.designer.reward_validity_hint') }}</span>
                        @error('state.reward_validity_days')<span class="mt-1 block text-xs text-danger-600">{{ $message }}</span>@enderror</label>
                </div>
                <div class="mt-6 space-y-3">
                    <label class="flex items-start gap-3 text-sm"><input type="checkbox" class="mt-0.5 rounded border-gray-300 text-primary-600" wire:model.live="state.auto_issue">
                        <span><span class="font-medium text-gray-950 dark:text-white">{{ __('stamps.designer.auto_issue') }}</span><span class="block text-xs text-gray-500">{{ __('stamps.designer.auto_issue_hint') }}</span></span></label>
                    <label class="flex items-start gap-3 text-sm"><input type="checkbox" class="mt-0.5 rounded border-gray-300 text-primary-600" wire:model.live="state.is_active">
                        <span><span class="font-medium text-gray-950 dark:text-white">{{ __('stamps.designer.active') }}</span><span class="block text-xs text-gray-500">{{ __('stamps.designer.active_hint') }}</span></span></label>
                </div>
            </section>
        </div>

        {{-- Save --}}
        <div class="sticky bottom-0 z-10 -mx-1 flex items-center justify-between gap-3 rounded-2xl border border-gray-200 bg-white/90 px-4 py-3 shadow-lg backdrop-blur dark:border-white/10 dark:bg-gray-900/90">
            <p class="text-xs text-gray-500">
                @if ($cardsIssued){{ trans_choice('stamps.designer.cards_issued', $cardsIssued, ['count' => $cardsIssued]) }}@else{{ __('stamps.designer.save_hint') }}@endif
            </p>
            <div class="flex gap-2">
                @if ($backUrl)<x-filament::button tag="a" :href="$backUrl" color="gray">{{ __('stamps.designer.back') }}</x-filament::button>@endif
                <x-filament::button wire:click="save" wire:loading.attr="disabled" wire:target="save" icon="heroicon-m-check">{{ __('stamps.designer.save') }}</x-filament::button>
            </div>
        </div>
    </div>

    {{-- ── Live preview ─────────────────────────────────────────────────── --}}
    <aside class="h-fit xl:sticky xl:top-20">
        <div class="mx-auto w-full max-w-[360px] rounded-[44px] bg-gray-950 p-3 shadow-2xl ring-1 ring-black/40">
            <div class="relative rounded-[34px] bg-black px-4 pb-8 pt-4">
                <div class="mx-auto mb-3 h-6 w-28 rounded-full bg-gray-900"></div>
                <div class="mb-4 flex items-center justify-between px-1 text-white">
                    <span class="text-sm underline underline-offset-4">{{ __('stamps.designer.done') }}</span>
                    <span class="grid size-7 place-items-center rounded-full bg-white text-xs font-bold text-black">•••</span>
                </div>
                <div class="relative" wire:loading.class="opacity-70" wire:target="design, state, applyPreset, uploadImage, uploadEmpty, uploadLogo, previewStamps, previewLocale">
                    {!! $preview !!}
                </div>
            </div>
        </div>
        <div class="mx-auto mt-4 max-w-[360px] space-y-3 rounded-2xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-gray-900">
            <label class="block">
                <span class="flex items-center justify-between text-xs font-medium text-gray-600 dark:text-gray-300"><span>{{ __('stamps.designer.preview_stamps') }}</span><span class="tabular-nums">{{ min($previewStamps, $required) }}/{{ $required }}</span></span>
                <input type="range" min="0" max="{{ $required }}" class="w-full accent-primary-600" wire:model.live="previewStamps">
            </label>
            <div class="grid grid-cols-2 gap-1 rounded-lg bg-gray-100 p-1 text-xs dark:bg-white/5">
                <button type="button" wire:click="$set('previewLocale', 'en')" @class(['rounded-md py-1.5 font-medium', 'bg-white shadow-sm dark:bg-gray-800' => $previewLocale === 'en'])>English</button>
                <button type="button" wire:click="$set('previewLocale', 'ar')" @class(['rounded-md py-1.5 font-medium', 'bg-white shadow-sm dark:bg-gray-800' => $previewLocale === 'ar'])>العربية</button>
            </div>
            <p class="text-center text-[11px] leading-relaxed text-gray-500">{{ __('stamps.designer.preview_hint') }}</p>
        </div>
    </aside>
</div>
