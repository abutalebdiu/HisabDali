{{-- M18.12 Commission invoices of every seller (admin). Added by hand (batch 14). --}}
@php
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;
@endphp
<x-layouts.admin :title="__('seller_dues.invoices.title')">
    @include('commission::partials.nav', ['active' => 'invoices'])
    <div class="flex flex-wrap items-center justify-between gap-3 mb-1">
        <h1 class="text-xl sm:text-2xl font-semibold">{{ __('seller_dues.invoices.title') }}</h1>
        @allowed('admin.commission.collect')
        <form method="POST" action="{{ route('admin.commission_invoices.make') }}">@csrf<button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('seller_dues.invoices.make') }}</button></form>
        @endallowed
    </div>
    <p class="text-sm text-gray-600 mb-4 max-w-3xl">{{ __('seller_dues.invoices.intro') }}</p>

    <div class="flex flex-wrap items-center gap-2 mb-4 text-sm">
        @foreach (__('seller_dues.invoices.tabs') as $key => $label)
            <a href="{{ route('admin.commission_invoices.index', array_filter(['show' => $key, 'q' => $search])) }}"
               @class(['whitespace-nowrap rounded-full px-3 py-1 ring-1 ring-inset', 'bg-indigo-600 text-white ring-indigo-600' => $tab === $key, 'bg-white text-gray-700 ring-gray-200 hover:bg-gray-50' => $tab !== $key])>{{ $label }}</a>
        @endforeach
        <form method="GET" action="{{ route('admin.commission_invoices.index') }}" class="flex gap-2 w-full sm:w-auto sm:ml-auto" role="search">
            <input type="hidden" name="show" value="{{ $tab }}">
            <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('seller_dues.invoices.search_placeholder') }}" class="input sm:w-64" aria-label="{{ __('ui.search') }}">
            <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        </form>
    </div>

    @if ($invoices->isEmpty())
        <p class="card text-gray-600">{{ $search === '' && $tab === 'all' ? __('seller_dues.invoices.empty') : __('ui.no_match') }}</p>
    @else
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ __('seller_dues.invoices.number') }}</th>
                        <th>{{ __('seller_dues.seller') }}</th>
                        <th>{{ __('seller_dues.invoices.month') }}</th>
                        <th class="text-right">{{ __('seller_dues.invoices.total') }}</th>
                        <th class="text-right">{{ __('seller_dues.invoices.unpaid') }}</th>
                        <th>{{ __('seller_dues.invoices.due_on') }}</th>
                        <th>{{ __('seller_dues.state_head') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($invoices as $invoice)
                        <tr>
                            <td class="whitespace-nowrap"><a href="{{ route('admin.commission_invoices.print', $invoice) }}" class="font-mono text-indigo-700 hover:underline">{{ $invoice->number }}</a></td>
                            <td><a href="{{ route('admin.seller_dues.show', $invoice->business_id) }}" class="hover:underline">{{ $invoice->business?->name }}</a></td>
                            <td class="whitespace-nowrap">{{ $invoice->month() }}</td>
                            <td class="text-right whitespace-nowrap">{{ $invoice->total_paisa < 0 ? '− ' : '' }}{{ Money::show(abs($invoice->total_paisa)) }}</td>
                            <td class="text-right whitespace-nowrap">{{ Money::show($invoice->unpaid_paisa) }}</td>
                            <td class="whitespace-nowrap">{{ Display::date($invoice->due_on) }}</td>
                            <td>@include('commission::partials.invoice_state')</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $invoices->links() }}</div>
    @endif
</x-layouts.admin>
