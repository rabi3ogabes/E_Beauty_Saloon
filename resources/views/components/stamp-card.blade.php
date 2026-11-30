@props(['data', 'size' => 'md', 'interactive' => false])
@php
    $d = $data['design'];
    $vars = "--sc-bg:{$d['background']};--sc-text:{$d['text']};--sc-accent:{$d['accent']};--sc-stamp:{$d['stamp']};--sc-empty:{$d['empty']}";
    $frame = $d['frame'];
    $empty = $d['empty_style'];
    $markLen = mb_strlen($data['wordmark']);
    $markSize = $markLen > 18 ? 4.6 : ($markLen > 12 ? 5.6 : ($markLen > 8 ? 7 : 8.6));
@endphp
{{-- A digital stamp card, styled like a wallet pass. Self-contained CSS (sc-*): it renders the same on the website,
     in the dashboard, the POS and the admin panel, whatever stylesheet the page has. --}}
<div {{ $attributes->class(['sc', 'sc-'.$size, 'sc-dark' => $data['dark'], 'sc-serif' => $d['font'] === 'serif']) }} style="{{ $vars }}" dir="{{ $data['dir'] }}" lang="{{ $data['l'] }}"
     role="img" aria-label="{{ $data['programName'] }} · {{ $data['count'] }}/{{ $data['required'] }} · {{ $data['name'] }}">
    <div class="sc-head">
        @if ($data['logo'])
            <img src="{{ $data['logo'] }}" alt="" class="sc-logo">
        @else
            <span class="sc-wordmark" style="font-size: {{ $markSize }}cqw">{{ $data['wordmark'] }}</span>
        @endif
        <span class="sc-count"><span class="sc-label">{{ $data['labelStamps'] }}</span><b dir="ltr">{{ $data['count'] }}/{{ $data['required'] }}</b></span>
    </div>

    <div class="sc-stamps" style="--sc-per-row: {{ $data['perRow'] }}">
        @foreach ($data['rows'] as $row)
            <div class="sc-row">
                @foreach ($row as $slot)
                    @php
                        $state = $slot['filled'] ? 'on' : 'off';
                        $showIcon = $slot['filled'] || in_array($empty, ['faded', 'tinted', 'icon'], true);
                    @endphp
                    <span @class(['sc-slot', 'sc-'.$state, 'sc-frame-'.$frame, 'sc-empty-'.$empty, 'sc-has-photo' => $slot['filled'] && $data['filledSrc']])>
                        @if ($slot['filled'])
                            @if ($data['filledSrc'])
                                <img src="{{ $data['filledSrc'] }}" alt="" class="sc-photo">
                            @else
                                {!! $data['icon'] !!}
                            @endif
                        @elseif ($empty === 'icon' && $data['emptySrc'])
                            <img src="{{ $data['emptySrc'] }}" alt="" class="sc-photo">
                        @elseif ($showIcon)
                            @if ($data['filledSrc'] && $empty === 'faded')
                                <img src="{{ $data['filledSrc'] }}" alt="" class="sc-photo">
                            @else
                                {!! $empty === 'icon' ? $data['emptyIcon'] : $data['icon'] !!}
                            @endif
                        @endif
                        @if ($slot['milestone'])
                            <span class="sc-badge">{{ $slot['milestone'] }}</span>
                        @elseif ($slot['last'] && ! $slot['filled'] && $data['design']['show_reward'])
                            <span class="sc-gift" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 11h16v9H4zM3 7h18v4H3zM12 7v13M12 7c-1.5-3-5-3.5-5.5-1.5S9.5 7 12 7zm0 0c1.5-3 5-3.5 5.5-1.5S14.5 7 12 7z" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/></svg></span>
                        @endif
                    </span>
                @endforeach
            </div>
        @endforeach
    </div>

    <div class="sc-foot">
        <div class="sc-who">
            <span class="sc-label">{{ $data['labelName'] }}</span>
            <span class="sc-name">{{ $data['name'] }}</span>
            @if ($data['ready'])
                <span class="sc-ready">✦ {{ $data['ready'][0] }}@if (count($data['ready']) > 1) <span>+{{ count($data['ready']) - 1 }}</span>@endif</span>
            @elseif ($d['show_reward'] && $data['reward'])
                <span class="sc-reward">{{ $data['required'] }} × <span class="sc-reward-ico">{!! $data['icon'] !!}</span> = {{ $data['reward'] }}</span>
            @endif
        </div>
        @if ($data['qr'])
            <div class="sc-qr">
                {!! $data['qr'] !!}
                @if ($d['show_code'] && $data['code'])<span class="sc-code" dir="ltr">{{ $data['code'] }}</span>@endif
            </div>
        @endif
    </div>
</div>

@once
<style>
    .sc { --sc-r: 18px; position: relative; width: 100%; max-width: 380px; aspect-ratio: 0.66; display: flex; flex-direction: column; gap: 4%; padding: 6.5% 6.5% 5.5%;
          background: var(--sc-bg); color: var(--sc-text); border-radius: var(--sc-r); box-shadow: 0 1px 0 rgba(255,255,255,.4) inset, 0 18px 40px -18px rgba(20,16,12,.45), 0 2px 6px rgba(20,16,12,.08);
          font-family: "Avenir Next", "Futura", "Jost", "Inter", ui-sans-serif, system-ui, sans-serif; overflow: hidden; container-type: inline-size; box-sizing: border-box; text-align: start; }
    .sc *, .sc *::before, .sc *::after { box-sizing: border-box; }
    .sc-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 4cqw; min-height: 12cqw; }
    .sc-logo { max-height: 13cqw; max-width: 52cqw; object-fit: contain; object-position: left center; }
    [dir=rtl] .sc-logo { object-position: right center; }
    .sc-wordmark { font-size: 8.6cqw; line-height: 1; letter-spacing: .04em; font-weight: 600; text-transform: uppercase; color: var(--sc-text); max-width: 60cqw; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .sc-serif .sc-wordmark { font-family: "Playfair Display", "Cormorant Garamond", "Didot", Georgia, serif; font-weight: 500; letter-spacing: .03em; }
    .sc-count { display: flex; flex-direction: column; align-items: flex-end; line-height: 1.1; color: var(--sc-accent); }
    .sc-count b { font-size: 5.2cqw; font-weight: 700; color: var(--sc-text); }
    .sc-label { font-size: 3.6cqw; letter-spacing: .08em; text-transform: uppercase; opacity: .9; font-weight: 400; }
    [lang=ar] .sc-label { letter-spacing: 0; }
    .sc-stamps { flex: 1; display: flex; flex-direction: column; justify-content: center; gap: 3.6cqw; padding-block: 1cqw 3cqw; }
    .sc-row { display: flex; justify-content: center; gap: 3.4cqw; }
    .sc-slot { --w: min(18cqw, calc((100cqw - 13cqw - (var(--sc-per-row) - 1) * 3.4cqw) / var(--sc-per-row))); position: relative; width: var(--w); aspect-ratio: 1; display: grid; place-items: center; color: var(--sc-stamp); flex: none; }
    .sc-frame-oval { aspect-ratio: .74; border-radius: 999px; }
    .sc-frame-circle { border-radius: 999px; }
    .sc-frame-square { border-radius: 24%; }
    .sc-frame-oval, .sc-frame-circle, .sc-frame-square { border: max(1.2px, .45cqw) solid var(--sc-frame, currentColor); }
    .sc-ico { width: 100%; height: 100%; display: block; }
    .sc-frame-oval .sc-ico, .sc-frame-circle .sc-ico, .sc-frame-square .sc-ico { width: 74%; height: 74%; }
    .sc-photo { width: 100%; height: 100%; object-fit: contain; display: block; }
    .sc-frame-oval .sc-photo, .sc-frame-circle .sc-photo, .sc-frame-square .sc-photo { object-fit: cover; border-radius: inherit; }
    .sc-frame-oval.sc-has-photo, .sc-frame-circle.sc-has-photo, .sc-frame-square.sc-has-photo { border-width: 0; overflow: hidden; }
    .sc-frame-none.sc-has-photo .sc-photo { border-radius: 999px; object-fit: cover; }
    /* Empty stamps */
    .sc-off { color: var(--sc-empty); }
    .sc-off.sc-empty-outline .sc-ico, .sc-off.sc-empty-solid .sc-ico { display: none; }
    .sc-off.sc-empty-outline { --sc-frame: color-mix(in srgb, currentColor 75%, transparent); }
    .sc-off.sc-empty-outline.sc-frame-none { border: max(1.2px, .45cqw) dashed color-mix(in srgb, currentColor 45%, transparent); border-radius: 999px; }
    .sc-off.sc-empty-faded { --sc-frame: color-mix(in srgb, currentColor 25%, transparent); }
    .sc-off.sc-empty-faded > .sc-ico, .sc-off.sc-empty-faded > .sc-photo { opacity: .22; }
    .sc-off.sc-empty-solid { background: currentColor; border-color: currentColor; }
    .sc-off.sc-empty-solid.sc-frame-none { border-radius: 999px; }
    .sc-off.sc-empty-tinted, .sc-off.sc-empty-icon { opacity: 1; }
    .sc-badge { position: absolute; top: -9%; inset-inline-end: -22%; transform: rotate(-14deg); padding: .4cqw 1.4cqw; border-radius: 999px; background: var(--sc-accent); color: var(--sc-bg);
                font-size: 2.5cqw; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; white-space: nowrap; box-shadow: 0 2px 6px rgba(0,0,0,.15); }
    .sc-gift { position: absolute; bottom: -6%; inset-inline-end: -10%; width: 34%; aspect-ratio: 1; border-radius: 999px; background: var(--sc-bg); color: var(--sc-accent); display: grid; place-items: center; padding: 5%; box-shadow: 0 0 0 max(1px, .3cqw) var(--sc-accent); }
    .sc-gift svg { width: 100%; height: 100%; }
    .sc-foot { display: flex; flex-direction: column; gap: 4cqw; }
    .sc-who { display: flex; flex-direction: column; gap: .6cqw; min-width: 0; }
    .sc-name { font-size: 6.8cqw; font-weight: 700; line-height: 1.15; color: var(--sc-text); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .sc-reward { display: inline-flex; align-items: center; gap: 1cqw; font-size: 3.3cqw; color: var(--sc-accent); opacity: .95; margin-top: .6cqw; }
    .sc-reward-ico { display: inline-block; width: 4.2cqw; height: 4.2cqw; color: var(--sc-stamp); }
    .sc-reward-ico .sc-ico { width: 100%; height: 100%; }
    .sc-ready { align-self: flex-start; margin-top: 1cqw; padding: 1cqw 2.6cqw; border-radius: 999px; background: var(--sc-accent); color: var(--sc-bg); font-size: 3.4cqw; font-weight: 600; }
    .sc-qr { align-self: center; display: flex; flex-direction: column; align-items: center; gap: 1.4cqw; padding: 3cqw 3cqw 2cqw; background: #fff; border-radius: 2.4cqw; }
    .sc-qr svg { width: 40cqw; height: 40cqw; display: block; }
    .sc-qr svg path { fill: #111 !important; }
    .sc-code { font: 600 2.9cqw/1 ui-monospace, "SF Mono", Menlo, monospace; letter-spacing: .14em; color: #111; }
    .sc-sm { max-width: 260px; }
    .sc-lg { max-width: 420px; }
</style>
@endonce
