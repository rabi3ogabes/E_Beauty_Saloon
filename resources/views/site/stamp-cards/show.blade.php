<x-layouts.site :title="($program->getTranslation('name', app()->getLocale(), false) ?: $program->getTranslation('name', 'en', false)).' · '.tenant()->name" :description="__('stamps.site.meta')">
    @push('head')<meta name="robots" content="noindex, nofollow">@endpush
    @php
        $name = $program->getTranslation('name', app()->getLocale(), false) ?: $program->getTranslation('name', 'en', false);
        $reward = $program->getTranslation('reward', app()->getLocale(), false) ?: $program->getTranslation('reward', 'en', false);
    @endphp
    <section class="container-luxe max-w-xl py-8 sm:py-12" x-data="{ v: @js(\App\Http\Controllers\Site\StampCardController::versionTag($card)) }"
             x-init="setInterval(async () => { if (document.hidden) return; try { const r = await fetch(@js(route('stamp-cards.version', $card)), { headers: { Accept: 'application/json' } }); const j = await r.json(); if (j.v !== v) location.reload(); } catch (e) {} }, 15000)">
        <header class="text-center">
            <p class="eyebrow">{{ tenant()->name }}</p>
            <h1 class="mt-2 text-3xl font-semibold sm:text-4xl">{{ $name }}</h1>
        </header>

        @if (session('status'))<p class="mt-6 rounded-xl bg-success/10 px-4 py-3 text-center text-sm text-success">{{ session('status') }}</p>@endif

        @if ($rewards->isNotEmpty())
            <div class="mt-6 rounded-(--radius-card) bg-ink px-5 py-4 text-center text-ivory shadow-soft" role="status">
                <p class="text-[11px] font-semibold uppercase tracking-[0.22em] text-gold">{{ trans_choice('stamps.site.ready_title', $rewards->count()) }}</p>
                @foreach ($rewards as $r)
                    <p class="mt-1 font-display text-xl">✦ {{ $r->getTranslation('label', app()->getLocale(), false) ?: $r->getTranslation('label', 'en', false) }}</p>
                    @if ($r->expires_at)<p class="text-xs text-ivory/70">{{ __('stamps.site.valid_until', ['date' => $r->expires_at->translatedFormat('j F Y')]) }}</p>@endif
                @endforeach
                <p class="mt-2 text-sm text-ivory/80">{{ __('stamps.site.ready_body') }}</p>
            </div>
        @endif

        <div class="mx-auto mt-8 w-full max-w-[380px]">
            <x-stamp-card :data="$data" size="lg" />
        </div>

        {{-- Wallets --}}
        <div class="mx-auto mt-6 flex max-w-[380px] flex-col gap-3">
            @if ($apple)
                <a href="{{ route('stamp-cards.apple', $card) }}" class="flex min-h-12 items-center justify-center gap-3 rounded-xl bg-black px-5 text-white transition hover:bg-black/85" data-wallet="apple">
                    <svg viewBox="0 0 24 24" class="size-6" aria-hidden="true"><rect x="2.5" y="4" width="19" height="16" rx="3" fill="#fff"/><path d="M2.5 9h19" stroke="#000" stroke-width="1.4"/><rect x="2.5" y="4" width="19" height="3.2" rx="1.6" fill="#33AAFF"/><rect x="2.5" y="7" width="19" height="3" fill="#FFB400"/><rect x="2.5" y="9.8" width="19" height="3" fill="#FF3B30"/></svg>
                    <span class="text-left leading-tight"><span class="block text-[11px] opacity-80">{{ __('stamps.site.add_to') }}</span><span class="block text-[17px] font-semibold">Apple Wallet</span></span>
                </a>
            @endif
            @if ($google)
                <a href="{{ route('stamp-cards.google', $card) }}" class="flex min-h-12 items-center justify-center gap-3 rounded-xl bg-[#1f1f1f] px-5 text-white transition hover:bg-black" data-wallet="google" rel="noopener">
                    <svg viewBox="0 0 24 24" class="size-6" aria-hidden="true"><path fill="#4285F4" d="M21.6 12.2c0-.7-.1-1.4-.2-2H12v3.8h5.4a4.6 4.6 0 0 1-2 3v2.5h3.2c1.9-1.7 3-4.3 3-7.3z"/><path fill="#34A853" d="M12 22c2.7 0 5-.9 6.6-2.4l-3.2-2.5c-.9.6-2 1-3.4 1-2.6 0-4.8-1.8-5.6-4.1H3.1v2.6A10 10 0 0 0 12 22z"/><path fill="#FBBC05" d="M6.4 14a6 6 0 0 1 0-3.9V7.5H3.1a10 10 0 0 0 0 9z"/><path fill="#EA4335" d="M12 5.9c1.5 0 2.8.5 3.8 1.5l2.9-2.9A10 10 0 0 0 3.1 7.5l3.3 2.6C7.2 7.7 9.4 5.9 12 5.9z"/></svg>
                    <span class="text-left leading-tight"><span class="block text-[11px] opacity-80">{{ __('stamps.site.add_to') }}</span><span class="block text-[17px] font-semibold">Google Wallet</span></span>
                </a>
            @endif
            <div x-data="{ open: false }" class="text-center">
                <button type="button" class="text-sm text-muted underline-offset-4 hover:underline" x-on:click="open = !open">{{ __('stamps.site.home_screen') }}</button>
                <p x-show="open" x-transition class="mt-2 rounded-xl bg-white/70 px-4 py-3 text-sm text-muted">{{ __('stamps.site.home_screen_help') }}</p>
            </div>
        </div>

        {{-- How it works --}}
        <div class="card mt-10 p-6">
            <h2 class="text-lg font-semibold">{{ __('stamps.site.how_title') }}</h2>
            <ol class="mt-4 space-y-3 text-sm">
                <li class="flex gap-3"><span class="grid size-7 shrink-0 place-items-center rounded-full bg-ivory font-semibold text-gold-dark">1</span><span>{{ __('stamps.site.how_1') }}</span></li>
                <li class="flex gap-3"><span class="grid size-7 shrink-0 place-items-center rounded-full bg-ivory font-semibold text-gold-dark">2</span><span>{{ trans_choice('stamps.site.how_2', $program->stamps_required, ['count' => $program->stamps_required]) }}</span></li>
                <li class="flex gap-3"><span class="grid size-7 shrink-0 place-items-center rounded-full bg-ivory font-semibold text-gold-dark">3</span><span>{{ __('stamps.site.how_3', ['reward' => $reward]) }}</span></li>
            </ol>
            @if ($program->milestoneLabels())
                <ul class="mt-4 space-y-1 border-t hairline pt-4 text-sm text-muted">
                    @foreach ($program->milestoneLabels() as $at => $label)
                        <li>✦ {{ __('stamps.site.milestone', ['n' => $at, 'reward' => $label[app()->getLocale() === 'ar' ? 'ar' : 'en']]) }}</li>
                    @endforeach
                </ul>
            @endif
            @if ($terms)<p class="mt-4 border-t hairline pt-4 text-xs text-muted">{{ $terms }}</p>@endif
        </div>

        @if ($history->isNotEmpty())
            <div class="mt-6">
                <h2 class="text-sm font-semibold uppercase tracking-wider text-muted">{{ __('stamps.site.history') }}</h2>
                <ul class="mt-3 divide-y hairline rounded-(--radius-card) border hairline bg-white/60">
                    @foreach ($history as $e)
                        <li class="flex items-center justify-between gap-3 px-4 py-3 text-sm">
                            <span>{{ trans_choice('stamps.events.'.$e->type, max(1, abs($e->qty)), ['qty' => abs($e->qty)]) }}</span>
                            <span class="text-xs text-muted">{{ $e->created_at?->translatedFormat('j M Y') }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if ($bookUrl)
            <div class="mt-10 text-center">
                <a href="{{ $bookUrl }}" class="btn-primary">{{ __('stamps.site.book') }}</a>
            </div>
        @endif
        <p class="mt-8 text-center text-xs text-muted">{{ __('stamps.site.private') }}</p>
    </section>
</x-layouts.site>
