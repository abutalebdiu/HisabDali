{{-- M54.03 The month with arrows. Needs $label, $before, $after, $route, $with (the rest of the address). Added by hand (batch 33). --}}
<nav class="mb-4 flex items-center gap-2 print:hidden" aria-label="{{ $label }}">
    <a class="btn-secondary" href="{{ route($route, ['month' => $before] + ($with ?? [])) }}" aria-label="{{ __('mess_money.before') }}">←</a>
    <span class="min-w-36 text-center font-semibold">{{ $label }}</span>
    @if ($after !== null)<a class="btn-secondary" href="{{ route($route, ['month' => $after] + ($with ?? [])) }}" aria-label="{{ __('mess_money.after') }}">→</a>@endif
</nav>
