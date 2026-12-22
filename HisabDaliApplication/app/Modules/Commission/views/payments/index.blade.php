{{-- M18.09 The check of commission payments (admin): the queue. Added by hand (batch 14), like the fee payment check. --}}
@php
    use App\Modules\Commission\Models\SellerPayment;
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;
@endphp
<x-layouts.admin :title="__('seller_dues.pay.admin_list')">
    @include('commission::partials.nav', ['active' => 'payments'])
    <h1 class="text-xl sm:text-2xl font-semibold mb-1">{{ __('seller_dues.pay.admin_list') }}</h1>
    <p class="text-sm text-gray-600 mb-4 max-w-3xl">{{ __('seller_dues.pay.admin_intro') }}</p>

    <div class="flex flex-wrap items-center gap-2 mb-4 text-sm">
        @foreach (SellerPayment::STATUSES as $status)
            <a href="{{ route('admin.seller_payments.index', array_filter(['show' => $status, 'q' => $search])) }}"
               @class(['whitespace-nowrap rounded-full px-3 py-1 ring-1 ring-inset', 'bg-indigo-600 text-white ring-indigo-600' => $tab === $status, 'bg-white text-gray-700 ring-gray-200 hover:bg-gray-50' => $tab !== $status])>{{ __('invoice_payments.options.status.'.$status) }} {{ Display::number($counts[$status]) }}</a>
        @endforeach
        <form method="GET" action="{{ route('admin.seller_payments.index') }}" class="flex gap-2 w-full sm:w-auto sm:ml-auto" role="search">
            <input type="hidden" name="show" value="{{ $tab }}">
            <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('ui.search_placeholder') }}" class="input sm:w-64" aria-label="{{ __('ui.search') }}">
            <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        </form>
    </div>

    @if ($payments->isEmpty())
        <p class="card text-gray-600">{{ $search === '' ? __('invoice_payments.empty') : __('ui.no_match') }}</p>
    @else
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ __('invoice_payments.sent_on') }}</th>
                        <th>{{ __('seller_dues.seller') }}</th>
                        <th>{{ __('invoice_payments.fields.txn_id') }}</th>
                        <th class="text-right">{{ __('invoice_payments.fields.amount_paid') }}</th>
                        <th class="text-right"><span class="sr-only">{{ __('ui.actions') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($payments as $payment)
                        <tr>
                            <td class="whitespace-nowrap">{{ Display::date($payment->created_at) }}</td>
                            <td>{{ $payment->business?->name }}</td>
                            <td>{{ $payment->methodLabel() }}<span class="block font-mono text-xs">{{ $payment->txn_id }}</span></td>
                            <td class="text-right whitespace-nowrap">{{ Money::show($payment->amount_paid_paisa) }}</td>
                            <td class="text-right"><a href="{{ route('admin.seller_payments.show', $payment) }}" class="btn-link !text-indigo-700">{{ __('ui.view') }}</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $payments->links() }}</div>
    @endif
</x-layouts.admin>
