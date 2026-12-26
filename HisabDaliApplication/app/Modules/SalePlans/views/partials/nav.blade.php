{{-- M63.05 The pages of instalments beside each other. Needs $at (list, report). Added by hand (batch 38). --}}
<nav class="mb-4 flex flex-wrap gap-2 text-sm" aria-label="{{ __('sale_plans.nav.label') }}">
    @foreach (['list' => 'index', 'report' => 'report'] as $key => $route)<a href="{{ route('panel.sale_plans.'.$route) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('sale_plans.nav.'.$key) }}</a>@endforeach
</nav>
