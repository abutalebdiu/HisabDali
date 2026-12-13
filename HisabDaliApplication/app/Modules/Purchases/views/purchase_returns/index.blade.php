{{-- M11.03 Purchase returns, newest first, with search. Written by hand (batch 4). --}}
@php use App\Support\Display; use App\Modules\Stock\Support\Num; @endphp
<x-layouts.panel :title="__('purchase_returns.title')">
    <h1 class="text-xl sm:text-2xl font-semibold mb-1">{{ __('purchase_returns.title') }}</h1>
    <p class="text-sm text-gray-600 mb-3 max-w-2xl">{{ __('purchase_returns.list_intro') }}</p>

    @include('purchases::partials.nav', ['current' => 'returns'])

    <form method="GET" action="{{ route('panel.purchases.returns') }}" class="flex gap-2 mb-4" role="search">
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('purchases.search_placeholder') }}" class="input max-w-sm" aria-label="{{ __('ui.search') }}">
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        @if ($search !== '')<a href="{{ route('panel.purchases.returns') }}" class="btn-link">{{ __('ui.clear') }}</a>@endif
    </form>

    @if ($returns->isEmpty())
        <p class="card text-gray-600">{{ $search === '' ? __('purchase_returns.none') : __('ui.no_match') }}</p>
    @else
        <ul class="space-y-2 sm:hidden">
            @foreach ($returns as $r)
                <li>
                    <a href="{{ route('panel.purchases.return_show', $r) }}" @class(['card !p-3 flex items-start justify-between gap-3', 'opacity-70' => $r->isReversed()])>
                        <span class="min-w-0">
                            <span class="font-medium block truncate">{{ $r->party?->name ?? __('purchases.cash_purchase') }}</span>
                            <span class="text-xs text-gray-500 block">{{ $r->number }} · {{ Display::date($r->voucher_date) }}@if ($r->ref) · {{ $r->ref->number }}@endif</span>
                        </span>
                        <span class="text-right shrink-0">
                            <span class="font-semibold block">{{ Display::money(Num::taka($r->total_paisa)) }}</span>
                            @if ($r->isReversed())<span class="rounded-full bg-gray-200 text-gray-700 px-2 py-0.5 text-xs">{{ __('purchases.options.status.reversed') }}</span>@endif
                        </span>
                    </a>
                </li>
            @endforeach
        </ul>
        <div class="card overflow-x-auto p-0 hidden sm:block">
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ __('purchases.fields.number') }}</th>
                        <th>{{ __('purchases.fields.voucher_date') }}</th>
                        <th>{{ __('purchases.fields.party_id') }}</th>
                        <th>{{ __('purchase_returns.from_purchase') }}</th>
                        <th class="text-right">{{ __('purchase_returns.value') }}</th>
                        <th>{{ __('purchases.fields.status') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($returns as $r)
                        <tr @class(['opacity-70' => $r->isReversed()])>
                            <td><a href="{{ route('panel.purchases.return_show', $r) }}" class="btn-link !px-0">{{ $r->number }}</a></td>
                            <td>{{ Display::date($r->voucher_date) }}</td>
                            <td>{{ $r->party?->name ?? __('purchases.cash_purchase') }}</td>
                            <td>{{ $r->ref?->number }}</td>
                            <td class="text-right">{{ Display::money(Num::taka($r->total_paisa)) }}</td>
                            <td>{{ __('purchases.options.status.'.$r->status) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $returns->links() }}</div>
    @endif
</x-layouts.panel>
