{{-- M67.03 The tabs of orders for events. $at: orders, to_make or report. Added by hand (batch 40). --}}
@php $tabs = ['orders' => 'panel.bake_orders.index', 'to_make' => 'panel.bake_orders.to_make', 'report' => 'panel.bake_orders.report']; @endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('bake_orders.title') }}">
    @foreach ($tabs as $key => $route)<a href="{{ route($route) }}" @if (($at ?? null) === $key) aria-current="page" @endif @class(['rounded-full border px-4 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => ($at ?? null) === $key, 'border-gray-200 bg-white text-gray-600' => ($at ?? null) !== $key])>{{ __('bake_orders.nav.'.$key) }}</a>@endforeach
</nav>
