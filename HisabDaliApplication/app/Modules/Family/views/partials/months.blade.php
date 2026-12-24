{{-- M53.02 The month with arrows. Needs $label, $before, $after, $route, $with (the rest of the address). Added by hand (batch 32). --}}
<nav class="mb-4 flex items-center gap-2" aria-label="{{ $label }}">
    <a class="btn-secondary" href="{{ route($route, ['month' => $before] + $with) }}" aria-label="{{ __('family.costs.before') }}">←</a>
    <span class="min-w-32 text-center font-semibold">{{ $label }}</span>
    @if ($after !== null)<a class="btn-secondary" href="{{ route($route, ['month' => $after] + $with) }}" aria-label="{{ __('family.costs.after') }}">→</a>@endif
</nav>
