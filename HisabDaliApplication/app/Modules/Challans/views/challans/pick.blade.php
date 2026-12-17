{{--
    M12.09 New challan, step 1: pick the sale or the sales order to deliver
    (the newest posted sales not made from an order, and the orders).
    Written by hand.
--}}
@php
    use App\Support\Display;
    use App\Modules\Ledger\Support\Money;
@endphp
<x-layouts.panel :title="__('challans.new')">
    <a href="{{ route('panel.challans.index') }}" class="btn-link !px-0">← {{ __('challans.title') }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-1 mb-1">{{ __('challans.new') }}</h1>
    <p class="help mb-4">{{ __('challans.pick_help') }}</p>

    <div class="grid gap-4 lg:grid-cols-2">
        <section class="card p-0">
            <h2 class="font-semibold px-4 pt-4">{{ __('challans.pick_sale') }}</h2>
            <ul class="divide-y">
                @forelse ($sales as $sale)
                    <li class="px-4 py-2 flex justify-between gap-2 text-sm">
                        <span>{{ $sale->number }} · {{ Display::date($sale->voucher_date) }} · {{ $sale->party?->name ?? __('challans.cash_buyer') }}</span>
                        <a href="{{ route('panel.challans.create', ['sale' => $sale->getKey()]) }}" class="btn-link">{{ __('challans.pick') }}</a>
                    </li>
                @empty
                    <li class="px-4 py-3 text-sm text-gray-600">{{ __('challans.no_sales') }}</li>
                @endforelse
            </ul>
        </section>
        <section class="card p-0">
            <h2 class="font-semibold px-4 pt-4">{{ __('challans.pick_order') }}</h2>
            <ul class="divide-y">
                @forelse ($orders as $order)
                    <li class="px-4 py-2 flex justify-between gap-2 text-sm">
                        <span>{{ $order->displayNumber() }} · {{ Display::date($order->ordered_on) }} · {{ $order->customerName() }} · {{ Money::show((int) $order->total_paisa) }}</span>
                        <a href="{{ route('panel.challans.create', ['order' => $order->getKey()]) }}" class="btn-link">{{ __('challans.pick') }}</a>
                    </li>
                @empty
                    <li class="px-4 py-3 text-sm text-gray-600">{{ __('challans.no_orders') }}</li>
                @endforelse
            </ul>
        </section>
    </div>
</x-layouts.panel>
