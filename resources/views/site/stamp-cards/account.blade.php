<div class="space-y-6">
    @if ($cards->isEmpty())
        <div class="card p-8 text-center">
            <p class="font-display text-lg">{{ __('stamps.site.account_empty') }}</p>
            <a href="{{ route('stamp-cards.index') }}" class="btn-primary mt-4">{{ __('stamps.site.get_card') }}</a>
        </div>
    @else
        <div class="grid gap-8 sm:grid-cols-2">
            @foreach ($cards as $c)
                <a href="{{ route('stamp-cards.show', $c['model']) }}" class="group block">
                    <div class="mx-auto max-w-[320px] transition group-hover:-translate-y-0.5"><x-stamp-card :data="$c['data']" /></div>
                    <p class="mt-3 text-center text-sm font-medium">
                        @if ($c['rewards'] > 0)<span class="text-gold-dark">✦ {{ trans_choice('stamps.site.ready_title', $c['rewards']) }}</span> · @endif
                        {{ __('stamps.site.open_mine') }} →
                    </p>
                </a>
            @endforeach
        </div>
        @if ($more)
            <p class="text-center"><a href="{{ route('stamp-cards.index') }}" class="btn-ghost">{{ __('stamps.site.more_cards') }}</a></p>
        @endif
    @endif
</div>
