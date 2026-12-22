{{-- M17.07, M24.07 Online orders of every shop (/admin/shop_orders): what is late first, all of them with filters, sums over what was found, CSV. Needs $filters (AdminOrders), $orders, $totals, $commission (order id => paisa), $seller, $districts, $counts. Added by hand (batch 13, batch 15). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\SellerOrders\Models\SellerOrder; use App\Modules\ShopOrders\Support\AdminOrders; use App\Support\Display;
    $time = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '—';
    $keep = $filters->keep();
    $signed = fn (int $paisa) => ($paisa < 0 ? '− ' : '').Money::show(abs($paisa));
    $choices = [
        'state' => collect(AdminOrders::STATES)->mapWithKeys(fn ($s) => [$s => __('seller_orders.options.state.'.$s)])->all(),
        'district' => $districts,
        'payment' => array_map(fn ($p) => $p['title'], (array) __('site.checkout.payments')),
        'money' => __('shop_order.admin.money'),
    ];
@endphp
<x-layouts.admin :title="__('shop_order.admin.title')">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-xl font-semibold">{{ __('shop_order.admin.title') }}</h1>
        <a href="{{ route('admin.shop_orders.export', $keep + ['status' => $filters->tab]) }}" class="btn-secondary">{{ __('shop_order.admin.export') }}</a>
    </div>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('shop_order.admin.intro') }}</p>

    @include('sellers::partials.status_tabs', ['route' => 'admin.shop_orders.index', 'statuses' => __('shop_order.admin.tabs'), 'status' => $filters->tab, 'counts' => $counts, 'keep' => $keep])

    <form method="GET" action="{{ route('admin.shop_orders.index') }}" class="card mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4" role="search">
        <input type="hidden" name="status" value="{{ $filters->tab }}">
        @if ($filters->seller)<input type="hidden" name="seller" value="{{ $filters->seller }}">@endif
        <div class="sm:col-span-2"><label for="q" class="label">{{ __('ui.search') }}</label><input type="search" id="q" name="q" value="{{ $filters->search }}" placeholder="{{ __('shop_order.admin.search') }}" class="input"></div>
        @foreach ($choices as $key => $list)
            <div><label for="{{ $key }}" class="label">{{ __('shop_order.admin.filters.'.$key) }}</label>
                <select id="{{ $key }}" name="{{ $key }}" class="input"><option value="">{{ __('shop_order.admin.any') }}</option>@foreach ($list as $value => $label)<option value="{{ $value }}" @selected($filters->{$key} === (string) $value)>{{ $label }}</option>@endforeach</select></div>
        @endforeach
        @foreach (['from', 'to'] as $key)
            <div><label for="{{ $key }}" class="label">{{ __('shop_order.admin.filters.'.$key) }}</label><input type="date" id="{{ $key }}" name="{{ $key }}" value="{{ $filters->{$key} }}" class="input"></div>
        @endforeach
        <div class="flex items-end gap-2">
            <button type="submit" class="btn-secondary">{{ __('shop_order.admin.more') }}</button>
            @if ($keep !== [])<a href="{{ route('admin.shop_orders.index', ['status' => $filters->tab]) }}" class="btn-link">{{ __('ui.clear') }}</a>@endif
        </div>
    </form>

    @if ($seller)
        <p class="mb-4 text-sm">{{ __('shop_order.admin.only_seller', ['name' => $seller->name]) }} @allowed('admin.commission.view') · <a href="{{ route('admin.seller_dues.show', $seller) }}" class="text-indigo-700 hover:underline">{{ __('shop_order.admin.seller_dues') }}</a>@endallowed</p>
    @endif

    @if ($orders->isEmpty())
        <p class="card text-gray-600">{{ $keep === [] ? __('shop_order.admin.empty') : __('ui.no_match') }}</p>
    @else
        <dl class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-6">
            @foreach (['orders' => Display::number($totals['orders']), 'goods' => Money::show($totals['goods']), 'delivery' => Money::show($totals['delivery']), 'total' => Money::show($totals['total']), 'commission' => $signed($totals['commission']), 'dues' => Money::show($totals['dues'])] as $key => $value)
                <div class="card" @if ($key === 'dues') title="{{ __('shop_order.admin.dues_help') }}" @endif><dt class="text-xs text-gray-500">{{ __('shop_order.admin.totals.'.$key) }}</dt><dd class="mt-1 font-semibold">{{ $value }}</dd>
                    @if ($key === 'orders' && $totals['lost'] > 0)<dd class="text-xs text-gray-500">{{ __('shop_order.admin.lost', ['count' => Display::number($totals['lost'])]) }}</dd>@endif</div>
            @endforeach
        </dl>
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr>
                    @foreach (__('shop_order.admin.columns') as $key => $label)<th @class(['text-right' => in_array($key, ['commission', 'total'], true)])>{{ $label }}</th>@endforeach
                </tr></thead>
                <tbody>
                    @foreach ($orders as $order)
                        <tr>
                            <td class="whitespace-nowrap font-mono"><a href="{{ route('admin.shop_orders.show', $order->number) }}" class="text-indigo-700 hover:underline">{{ $order->number }}</a>@if ($order->shopOrder)<span class="block text-xs text-gray-500">{{ $order->shopOrder->number }}</span>@endif</td>
                            <td>{{ $order->business?->name ?? '—' }}</td>
                            <td class="whitespace-nowrap">{{ $order->buyer_name }}<span class="block text-xs text-gray-500">{{ Display::digits($order->maskedMobile()) }}</span></td>
                            <td>@include('seller_orders::seller_orders.badge', ['order' => $order])@if ($order->isLate()) <span class="rounded-full bg-rose-100 px-2 py-0.5 text-xs text-rose-800">{{ __('seller_order.late') }}</span>@endif</td>
                            <td class="whitespace-nowrap">{{ $time($order->placed_at) }}</td>
                            <td class="whitespace-nowrap">{{ $order->isOpen() || $order->state === SellerOrder::HANDED_OVER ? $time($order->state === SellerOrder::NEW ? $order->answer_by : $order->deliver_by) : '—' }}</td>
                            <td class="whitespace-nowrap text-right">{{ isset($commission[(string) $order->id]) ? $signed($commission[(string) $order->id]) : '—' }}</td>
                            <td class="whitespace-nowrap text-right">{{ Money::show($order->total_paisa) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $orders->links() }}</div>
    @endif
</x-layouts.admin>
