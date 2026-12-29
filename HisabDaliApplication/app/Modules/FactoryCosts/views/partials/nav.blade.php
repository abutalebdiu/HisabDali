{{-- M70.04 The tabs of the cost of products. $at: products or costs. Added by hand (batch 42). --}}
@include('factory_goods::partials.nav', ['at' => 'costs'])
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('factory_costs.title') }}">
    @foreach (['products' => 'index', 'costs' => 'costs'] as $key => $route)<a href="{{ route('panel.factory_costs.'.$route) }}" @if (($at ?? null) === $key) aria-current="page" @endif @class(['rounded-lg border px-3 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => ($at ?? null) === $key, 'border-gray-200 bg-white text-gray-600' => ($at ?? null) !== $key])>{{ __('factory_costs.nav.'.$key) }}</a>@endforeach
</nav>
