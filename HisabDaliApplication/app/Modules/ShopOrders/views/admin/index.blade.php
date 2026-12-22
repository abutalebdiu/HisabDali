{{-- M17.07 Online orders of every shop (/admin/shop_orders): what is late first; only to look at. Needs $orders, $search, $tab, $counts. Added by hand (batch 13). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\SellerOrders\Models\SellerOrder; use App\Support\Display;
    $time = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '—';
@endphp
<x-layouts.admin :title="__('shop_order.admin.title')">
    <h1 class="text-xl font-semibold">{{ __('shop_order.admin.title') }}</h1>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('shop_order.admin.intro') }}</p>

    @include('sellers::partials.status_tabs', ['route' => 'admin.shop_orders.index', 'statuses' => __('shop_order.admin.tabs'), 'status' => $tab, 'counts' => $counts, 'keep' => ['q' => $search]])

    <form method="GET" action="{{ route('admin.shop_orders.index') }}" class="mb-4 flex flex-wrap gap-2" role="search">
        <input type="hidden" name="status" value="{{ $tab }}">
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('shop_order.admin.search') }}" class="input max-w-sm" aria-label="{{ __('ui.search') }}">
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        @if ($search !== '')<a href="{{ route('admin.shop_orders.index', ['status' => $tab]) }}" class="btn-link">{{ __('ui.clear') }}</a>@endif
    </form>

    @if ($orders->isEmpty())
        <p class="card text-gray-600">{{ $search === '' ? __('shop_order.admin.empty') : __('ui.no_match') }}</p>
    @else
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr>
                    @foreach (__('shop_order.admin.columns') as $key => $label)<th @class(['text-right' => $key === 'total'])>{{ $label }}</th>@endforeach
                </tr></thead>
                <tbody>
                    @foreach ($orders as $order)
                        <tr>
                            <td class="whitespace-nowrap font-mono">{{ $order->number }}@if ($order->shopOrder)<span class="block text-xs text-gray-500">{{ $order->shopOrder->number }}</span>@endif</td>
                            <td>{{ $order->business?->name ?? '—' }}</td>
                            <td class="whitespace-nowrap">{{ $order->buyer_name }}<span class="block text-xs text-gray-500">{{ Display::digits($order->maskedMobile()) }}</span></td>
                            <td>@include('seller_orders::seller_orders.badge', ['order' => $order])@if ($order->isLate()) <span class="rounded-full bg-rose-100 px-2 py-0.5 text-xs text-rose-800">{{ __('seller_order.late') }}</span>@endif</td>
                            <td class="whitespace-nowrap">{{ $time($order->placed_at) }}</td>
                            <td class="whitespace-nowrap">{{ $order->isOpen() || $order->state === SellerOrder::HANDED_OVER ? $time($order->state === SellerOrder::NEW ? $order->answer_by : $order->deliver_by) : '—' }}</td>
                            <td class="whitespace-nowrap text-right">{{ Money::show($order->total_paisa) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $orders->links() }}</div>
    @endif
</x-layouts.admin>
