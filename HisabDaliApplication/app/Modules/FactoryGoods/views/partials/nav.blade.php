{{-- M70 The tabs of a factory. $at: orders, needs, boms, goods, raw, report, buyers or costs. Added by hand (batch 41). --}}
@php
    use App\Support\Access\Access;
    $tabs = [
        'orders' => ['panel.factory_orders.index', 'commerce.factory.order.view'], 'needs' => ['panel.factory_orders.needs', 'commerce.factory.bom.view'], 'boms' => ['panel.factory_boms.index', 'commerce.factory.bom.view'],
        'goods' => ['panel.factory_goods.index', 'core.inventory.item.view'], 'raw' => ['panel.factory_goods.raw', 'core.inventory.item.view'], 'report' => ['panel.factory_orders.report', 'commerce.factory.order.view'],
        'buyers' => ['panel.factory_buyers.index', 'commerce.factory.buyer.view'], 'costs' => ['panel.factory_costs.index', 'commerce.factory.cost.view'],
    ];
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('factory_goods.nav.label') }}">
    @foreach ($tabs as $key => [$route, $may])
        @if (Route::has($route) && Access::allows($may) && ($key !== 'needs' || Access::allows('commerce.factory.order.view')))<a href="{{ route($route) }}" @if (($at ?? null) === $key) aria-current="page" @endif @class(['rounded-full border px-4 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => ($at ?? null) === $key, 'border-gray-200 bg-white text-gray-600' => ($at ?? null) !== $key])>{{ __('factory_goods.nav.'.$key) }}</a>@endif
    @endforeach
</nav>
