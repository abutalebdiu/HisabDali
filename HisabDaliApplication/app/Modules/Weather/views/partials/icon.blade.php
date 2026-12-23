{{-- M28.01 The look of a day as a drawing; the word always stands beside it. Needs $code, optional $class. Own drawings. Added by hand (batch 25). --}}
<svg viewBox="0 0 48 48" class="{{ $class ?? 'h-10 w-10' }} shrink-0" fill="none" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
@if ($code === 'clear')
    <circle cx="24" cy="24" r="9" fill="#fde68a" stroke="#d97706"/><path stroke="#d97706" d="M24 6v4M24 38v4M6 24h4M38 24h4M11.3 11.3l2.8 2.8M33.9 33.9l2.8 2.8M36.7 11.3l-2.8 2.8M14.1 33.9l-2.8 2.8"/>
@elseif ($code === 'fog')
    <path stroke="#64748b" d="M8 16h32M12 23h28M8 30h30M14 37h22"/>
@else
    <path fill="#e2e8f0" stroke="#64748b" d="M15 29a8 8 0 0 1 .7-16 11 11 0 0 1 20.6 3.3A6.5 6.5 0 0 1 35 29z"/>
    @if ($code === 'rain')<path stroke="#0284c7" d="M18 34l-1.5 4M25 34l-1.5 4M32 34l-1.5 4"/>
    @elseif ($code === 'heavy_rain')<path stroke="#0369a1" d="M15 33l-3 9M21 33l-3 9M27 33l-3 9M33 33l-3 9M39 33l-3 9"/>
    @elseif ($code === 'storm')<path stroke="#0284c7" d="M15 34l-2 6M36 34l-2 6"/><path fill="#fde68a" stroke="#d97706" d="M27 26l-7 10h5l-2 8 8-11h-5z"/>@endif
@endif
</svg>
