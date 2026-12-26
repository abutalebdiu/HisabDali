{{-- M62 The tabs of a clothing shop and tailor. $at: goods, sold, orders, work, deliveries, measures or sms. Added by hand (batch 37). --}}
@php
    use App\Support\Access\Access;
    $tabs = [
        'goods' => ['panel.cloth_goods.index', 'core.inventory.item.view'], 'sold' => ['panel.cloth_goods.sold', 'core.sales.sale.view'], 'orders' => ['panel.tailor_orders.index', 'commerce.tailoring.order.view'], 'work' => ['panel.tailor_work.index', 'commerce.tailoring.work.manage'],
        'deliveries' => ['panel.tailor_deliveries.index', 'commerce.tailoring.order.view'], 'measures' => ['panel.tailor_measures.index', 'commerce.tailoring.measure.view'], 'sms' => ['panel.tailor_sms.index', 'commerce.tailoring.sms.manage'],
    ];
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('cloth_goods.nav.label') }}">
    @foreach ($tabs as $key => [$route, $may])
        @if (Route::has($route) && Access::allows($may))<a href="{{ route($route) }}" @if (($at ?? null) === $key) aria-current="page" @endif @class(['rounded-full border px-4 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => ($at ?? null) === $key, 'border-gray-200 bg-white text-gray-600' => ($at ?? null) !== $key])>{{ __('cloth_goods.nav.'.$key) }}</a>@endif
    @endforeach
</nav>
