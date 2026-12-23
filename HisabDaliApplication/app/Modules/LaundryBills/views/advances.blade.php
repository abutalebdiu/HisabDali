{{-- M43.05 Advances of cancelled orders and what a bill did not need (/panel/laundry_bills/advances). Needs $orders, $left (paisa by order), $accounts, $cash. Added by hand (batch 27). --}}
@php use App\Modules\LaundryOrders\Models\LaundryOrder; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; $can = Access::allows('core.sales.collection.reverse'); @endphp
<x-layouts.panel :title="__('laundry_bills.nav.advances')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('laundry_bills.nav.advances') }}</h1>
    <p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('laundry_bills.advances.intro') }}</p>
    @include('laundry_bills::partials.nav', ['at' => 'advances'])
    @if ($orders->isEmpty())<p class="card text-gray-600">{{ __('laundry_bills.advances.none') }}</p>
    @else
        <ul class="card divide-y divide-gray-100 p-0">
            @foreach ($orders as $order)
                @php $id = (string) $order->getKey(); $off = $order->state === LaundryOrder::CANCELLED; @endphp
                <li class="px-4 py-3">
                    <p class="flex flex-wrap justify-between gap-2"><span><span class="font-medium">{{ $order->name() }}</span> · {{ __('laundry_bills.order', ['n' => $order->number()]) }} <span class="text-sm text-gray-600">({{ __($off ? 'laundry_bills.advances.cancelled' : 'laundry_bills.advances.over') }})</span></span><span class="font-semibold tabular-nums">{{ __('laundry_bills.advances.left', ['sum' => Money::show($left[$id])]) }}</span></p>
                    @if ($can)
                        <details class="mt-2" @if ($errors->has('reason') && old('order_id') === $id) open @endif><summary class="cursor-pointer text-sm text-emerald-800">{{ __('laundry_bills.advances.back') }}</summary>
                            <p class="mt-1 text-sm text-gray-600">{{ __('laundry_bills.advances.back_help') }}</p>
                            <form method="POST" action="{{ route('panel.laundry_bills.back', $order) }}" class="mt-2 grid gap-2 sm:max-w-md" novalidate>@csrf<input type="hidden" name="order_id" value="{{ $id }}">
                                <x-form.select name="account_id" :label="__('laundry_bills.advances.from')" :options="$accounts" :value="$cash" />
                                <x-form.text name="reason" :label="__('laundry_bills.advances.why')" maxlength="250" required />
                                <div><button type="submit" class="btn-danger">{{ __('laundry_bills.advances.back') }}</button></div></form></details>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</x-layouts.panel>
