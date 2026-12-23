{{-- M80.12 Orders of packages (/admin/ad_package_orders): transaction IDs to compare first, then money to give back, then what runs, the next to end first. Needs $orders, $tab, $search, $counts. Added by hand (batch 22). --}}
@php use App\Modules\AdPackages\Models\AdPackageOrder; use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.admin :title="__('ad_package.admin.title')">
    @include('ad_packages::admin.nav', ['active' => 'orders'])
    <h1 class="text-xl font-semibold">{{ __('ad_package.admin.title') }}</h1>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('ad_package.admin.intro') }}</p>

    <nav class="mb-4 flex flex-wrap gap-2" aria-label="{{ __('ad_package.admin.title') }}">
        @foreach ($counts as $key => $n)
            <a href="{{ route('admin.ad_package_orders.index', array_filter(['show' => $key, 'q' => $search])) }}" @if ($tab === $key) aria-current="page" @endif
               @class(['rounded-full px-3 py-1.5 text-sm ring-1 ring-inset', 'bg-indigo-600 text-white ring-indigo-600' => $tab === $key, 'bg-white text-gray-700 ring-gray-300 hover:bg-gray-50' => $tab !== $key])>{{ __('ad_package.admin.tabs.'.$key) }} ({{ Display::number($n) }})</a>
        @endforeach
    </nav>
    <form method="GET" action="{{ route('admin.ad_package_orders.index') }}" class="mb-4 flex gap-2" role="search">
        <input type="hidden" name="show" value="{{ $tab }}">
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('ad_package.admin.search') }}" class="input max-w-sm" aria-label="{{ __('ui.search') }}">
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
    </form>

    @if ($orders->isEmpty())
        <p class="card text-gray-600">{{ __('ad_boosts.admin.empty') }}</p>
    @else
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>{{ __('ad_boosts.order.number') }}</th><th>{{ __('ad_package.admin.business') }}</th><th>{{ __('ad_boosts.admin.what') }}</th><th>{{ __('invoice_payments.fields.txn_id') }}</th><th class="text-right">{{ __('ad_boosts.order.total') }}</th><th>{{ __('ad_boosts.admin.stage') }}</th><th></th></tr></thead>
                <tbody>
                    @foreach ($orders as $order)
                        <tr>
                            <td class="whitespace-nowrap"><span class="font-mono">{{ $order->number }}</span><span class="block text-xs text-gray-600">{{ AdPackageOrder::day($order->created_at) }}</span></td>
                            <td>{{ $order->business?->name }}</td>
                            <td>{{ $order->what() }}@if ($order->starts_at)<span class="block text-xs text-gray-600">{{ AdPackageOrder::day($order->starts_at) }} – {{ AdPackageOrder::day($order->ends_at) }}</span>@endif</td>
                            <td class="font-mono text-xs">{{ $order->payments->first()?->txn_id ?? '—' }}</td>
                            <td class="whitespace-nowrap text-right">{{ $order->totalText() }}@if ($order->back_state === AdPackageOrder::DUE)<span class="block text-xs text-rose-700">{{ __('ad_boosts.admin.to_give', ['amount' => Money::show((int) $order->back_paisa)]) }}</span>@endif</td>
                            <td>@include('ad_packages::partials.stage')</td>
                            <td class="text-right"><a href="{{ route('admin.ad_package_orders.show', $order) }}" class="btn-link">{{ __('ui.view') }}</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $orders->links() }}</div>
    @endif
</x-layouts.admin>
