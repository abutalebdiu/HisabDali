{{--
    HisabDali's own mark: a basket (ডালি) with three bars and a leaf. Drawn
    in the page, so it also prints and needs no file. The name stands beside
    it, so it stays silent for a screen reader. The same drawing is in
    public/brand/icon.svg (favicon). Never on a paper of the user's business:
    that one carries the business's own logo.

    <x-brand.mark class="h-8 w-8" />         green tile
    <x-brand.mark class="h-8 w-8" plain />   no tile, for a coloured ground
--}}
@props(['plain' => false])
<svg xmlns="http://www.w3.org/2000/svg" viewBox="{{ $plain ? '88 70 336 382' : '0 0 512 512' }}" {{ $attributes->merge(['class' => 'shrink-0']) }} aria-hidden="true" focusable="false">
    @unless ($plain)<rect width="512" height="512" rx="112" fill="#059669"/>@endunless
    <g transform="translate(40.96 68.68) scale(.84)">
        <path fill="#FBBF24" d="M146 262V228a18 18 0 0 1 18-18h24a18 18 0 0 1 18 18V262ZM226 262V186a18 18 0 0 1 18-18h24a18 18 0 0 1 18 18V262ZM306 262V144a18 18 0 0 1 18-18h24a18 18 0 0 1 18 18V262Z"/>
        <path fill="none" stroke="#BEF264" stroke-width="13" stroke-linecap="round" d="M336 126V92"/>
        <path fill="#BEF264" d="M334 98C286 100 264 76 262 40 304 38 334 58 334 98ZM338 90C336 40 366 12 420 10 422 62 392 92 338 90Z"/>
        <path fill="#fff" d="M93 272H419a21 21 0 0 1 0 42H93a21 21 0 0 1 0-42ZM96 324H416C412 378 384 436 330 436H182C128 436 100 378 96 324Z"/>
        <path fill="none" stroke="#059669" stroke-width="14" stroke-linecap="round" d="M115 349h26m38 0h26m38 0h26m38 0h26m38 0h26M147 380h26m38 0h26m38 0h26m38 0h26M179 411h26m38 0h26m38 0h26"/>
    </g>
</svg>
