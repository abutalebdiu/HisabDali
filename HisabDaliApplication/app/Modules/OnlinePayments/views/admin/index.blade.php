{{-- M18.03 Every online payment (admin). Needs $payments, $counts, $tab, $search. Added by hand (batch 15). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.admin :title="__('online_payment.title')">
    @include('online_payments::partials.nav', ['active' => 'payments'])
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ __('online_payment.title') }}</h1>
    <p class="mb-4 max-w-3xl text-sm text-gray-600">{{ __('online_payment.intro') }}</p>

    <div class="mb-4 flex flex-wrap items-center gap-2 text-sm">
        @foreach ($counts as $key => $n)
            <a href="{{ route('admin.online_payments.index', array_filter(['show' => $key, 'q' => $search])) }}" @class(['whitespace-nowrap rounded-full px-3 py-1 ring-1 ring-inset', 'bg-indigo-600 text-white ring-indigo-600' => $tab === $key, 'bg-white text-gray-700 ring-gray-200 hover:bg-gray-50' => $tab !== $key])>{{ __('online_payment.tabs.'.$key) }} {{ Display::number($n) }}</a>
        @endforeach
        <form method="GET" action="{{ route('admin.online_payments.index') }}" class="flex w-full gap-2 sm:ml-auto sm:w-auto" role="search">
            <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('online_payment.search') }}" class="input sm:w-64" aria-label="{{ __('ui.search') }}">
            <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        </form>
    </div>

    @if ($payments->isEmpty())
        <p class="card text-gray-600">{{ $search === '' ? __('online_payment.empty') : __('ui.no_match') }}</p>
    @else
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>{{ __('online_payment.fields.number') }}</th><th>{{ __('online_payment.fields.about') }}</th><th>{{ __('online_payment.fields.way') }}</th><th class="text-right">{{ __('online_payment.fields.amount') }}</th><th>{{ __('online_payment.fields.state') }}</th><th>{{ __('online_payment.fields.txn_id') }}</th></tr></thead>
                <tbody>
                    @foreach ($payments as $payment)
                        <tr>
                            <td class="whitespace-nowrap"><a href="{{ route('admin.online_payments.show', $payment->number) }}" class="btn-link !px-0 font-mono !text-indigo-700">{{ $payment->number }}</a><span class="block text-xs text-gray-500">{{ Display::digits($payment->created_at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) }}</span></td>
                            <td class="whitespace-nowrap font-mono">{{ $payment->about() }}@if (! $payment->isForOrder())<span class="block font-sans text-xs text-gray-500">{{ $payment->purposeLabel() }}</span>@endif</td>
                            <td>{{ $payment->gatewayLabel() }}@if ($payment->sandbox)<span class="block text-xs text-amber-800">{{ __('online_payment.sandbox') }}</span>@endif</td>
                            <td class="whitespace-nowrap text-right">{{ Money::show($payment->amount_paisa) }}</td>
                            <td>{{ $payment->stateLabel() }}</td>
                            <td class="font-mono">{{ $payment->txn_id }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $payments->links() }}</div>
    @endif
</x-layouts.admin>
