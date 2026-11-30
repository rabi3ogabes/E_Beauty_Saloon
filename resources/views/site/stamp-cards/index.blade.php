<x-layouts.site :title="__('stamps.site.index_title').' · '.tenant()->name" :description="__('stamps.site.meta')">
    <section class="container-luxe py-10 sm:py-16">
        <header class="mx-auto max-w-2xl text-center" data-reveal>
            <p class="eyebrow">{{ __('stamps.site.eyebrow') }}</p>
            <h1 class="mt-3 text-4xl font-semibold leading-[1.1] sm:text-5xl">{{ __('stamps.site.index_title') }}</h1>
            <p class="mt-4 text-lg text-muted">{{ __('stamps.site.index_subtitle') }}</p>
        </header>

        @if ($programs->isEmpty())
            <p class="card mx-auto mt-10 max-w-md p-8 text-center text-muted">{{ __('stamps.site.none') }}</p>
        @else
            <div class="mt-12 grid justify-center gap-10 md:grid-cols-2 lg:grid-cols-3">
                @foreach ($programs as $p)
                    @php $m = $p['model']; @endphp
                    <div class="mx-auto flex w-full max-w-[340px] flex-col items-center gap-5" data-reveal>
                        <x-stamp-card :data="$p['data']" />
                        <div class="text-center">
                            <p class="font-display text-2xl">{{ $m->getTranslation('name', app()->getLocale(), false) ?: $m->getTranslation('name', 'en', false) }}</p>
                            <p class="mt-1 text-sm text-muted">{{ trans_choice('stamps.site.how_2', $m->stamps_required, ['count' => $m->stamps_required]) }} · {{ $m->getTranslation('reward', app()->getLocale(), false) ?: $m->getTranslation('reward', 'en', false) }}</p>
                        </div>
                        @if ($p['card'])
                            <a href="{{ route('stamp-cards.show', $p['card']) }}" class="btn-ghost w-full">{{ __('stamps.site.open_mine') }}</a>
                        @else
                            <a href="{{ route('stamp-cards.join', $m) }}" class="btn-primary w-full">{{ __('stamps.site.get_card') }}</a>
                        @endif
                    </div>
                @endforeach
            </div>
            @unless ($client)
                <p class="mt-10 text-center text-sm text-muted">{{ __('stamps.site.sign_in_note') }}</p>
            @endunless
        @endif
    </section>
</x-layouts.site>
