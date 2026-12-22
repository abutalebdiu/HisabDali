{{-- M15.14 Listing fees to check (/admin/big_listing_fees). Added by hand (batch 17). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.admin :title="__('big_listings.admin.fees_title')">
    @include('big_listings::partials.admin_nav', ['active' => 'fees'])
    <h1 class="text-xl font-semibold">{{ __('big_listings.admin.fees_title') }}</h1>
    <p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('big_listings.admin.fees_intro') }}</p>
    <p class="mt-2 mb-4 text-sm">{{ $fee === null ? __('big_listings.admin.fee_off') : __('big_listings.admin.fee_now', ['amount' => Money::show($fee['paisa']), 'days' => Display::number($fee['days'])]) }}
        @allowed('admin.settings.view')<a href="{{ route('admin.settings.shop') }}" class="text-indigo-700 hover:underline">{{ __('big_listings.admin.fee_change') }}</a>@endallowed</p>

    <nav class="mb-4 flex flex-wrap gap-2">
        @foreach ($counts as $state => $n)
            <a href="{{ route('admin.big_listing_fees.index', array_filter(['show' => $state, 'q' => $search])) }}" @if ($tab === $state) aria-current="page" @endif
               @class(['rounded-full px-3 py-1.5 text-sm ring-1 ring-inset', 'bg-indigo-600 text-white ring-indigo-600' => $tab === $state, 'bg-white text-gray-700 ring-gray-300 hover:bg-gray-50' => $tab !== $state])>{{ __('invoice_payments.options.status.'.$state) }} ({{ Display::number($n) }})</a>
        @endforeach
    </nav>

    <form method="GET" action="{{ route('admin.big_listing_fees.index') }}" class="mb-4 flex gap-2" role="search">
        <input type="hidden" name="show" value="{{ $tab }}">
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('ui.search_placeholder') }}" class="input max-w-sm" aria-label="{{ __('ui.search') }}">
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
    </form>

    @if ($fees->isEmpty())
        <p class="card text-gray-600">{{ __('big_listings.admin.empty') }}</p>
    @else
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>{{ __('big_listings.admin.seller') }}</th><th>{{ __('big_listings.admin.thing') }}</th><th>{{ __('invoice_payments.fields.txn_id') }}</th><th>{{ __('invoice_payments.fields.paid_on') }}</th><th class="text-right">{{ __('big_listings.admin.fee') }}</th><th></th></tr></thead>
                <tbody>
                    @foreach ($fees as $row)
                        <tr>
                            <td>{{ $row->business?->name }}</td>
                            <td>{{ $row->big?->listing?->title() }}</td>
                            <td>{{ $row->methodLabel() }}<span class="block font-mono text-xs text-gray-600">{{ $row->txn_id }}</span></td>
                            <td class="whitespace-nowrap">{{ Display::date($row->paid_on) }}</td>
                            <td class="whitespace-nowrap text-right">{{ Money::show($row->fee_paisa) }}</td>
                            <td class="text-right"><a href="{{ route('admin.big_listing_fees.show', $row) }}" class="btn-link">{{ __('ui.view') }}</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $fees->links() }}</div>
    @endif
</x-layouts.admin>
