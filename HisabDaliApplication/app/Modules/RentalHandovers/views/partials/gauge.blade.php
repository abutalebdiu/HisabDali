{{-- M39.02 A drawn fuel gauge with its needle. Needs $level (0 to 8, or null: no needle). Added by hand (batch 24). --}}
@php $angle = M_PI * (1 - ($level ?? 0) / 8); @endphp
<svg viewBox="0 0 48 30" class="h-8 w-12" aria-hidden="true" focusable="false">
    <path d="M6 25 A18 18 0 0 1 42 25" fill="none" stroke="#d1d5db" stroke-width="5" />
    <path d="M6 25 A18 18 0 0 1 7.4 18.1" fill="none" stroke="#e11d48" stroke-width="5" />
    <path d="M40.6 18.1 A18 18 0 0 1 42 25" fill="none" stroke="#059669" stroke-width="5" />
    @if ($level !== null)
        <line x1="24" y1="25" x2="{{ round(24 + 14 * cos($angle), 1) }}" y2="{{ round(25 - 14 * sin($angle), 1) }}" stroke="#111827" stroke-width="2.5" stroke-linecap="round" />
    @endif
    <circle cx="24" cy="25" r="3" fill="#111827" />
</svg>
