{{-- M67.03 One line on the morning page of the kitchen (M67.02): what orders need today. Reads by itself; nothing without orders. Added by hand (batch 40). --}}
@if (\App\Support\Access\Access::allows('commerce.bakery.order.view'))
    @php $needed = \App\Modules\BakeOrders\Support\OrderBook::toMake(\App\Support\Access\CurrentBusiness::get(), \App\Modules\BakeOrders\Support\OrderSettings::today(), \App\Modules\BakeOrders\Support\OrderSettings::today()); @endphp
    @if ($needed !== [])<p class="card mb-3 max-w-2xl !py-3 text-sm">{{ __('bake_orders.today_needs', ['goods' => implode(', ', array_map(fn (array $r) => $r['name'].' '.\App\Modules\CoreReports\Support\Fmt::qty($r['qty'], $r['unit']), $needed))]) }} <a href="{{ route('panel.bake_orders.to_make') }}" class="text-emerald-700 underline">{{ __('bake_orders.nav.to_make') }}</a></p>@endif
@endif
