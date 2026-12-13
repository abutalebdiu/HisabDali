{{--
    M12.05 Discount report: period (default this month) and person filter,
    totals (sales, sales with discount, total discount, discount as % of the
    bill before discount), discount by person against each person's role
    limit now, and the sales that had a discount. Written by hand (a report
    page, not a CRUD). Phone: cards; wider screens: tables.
--}}
@php
    use App\Support\Display;
    use App\Modules\Ledger\Support\Money;
    use App\Modules\Stock\Support\Num;
    $pct = fn (int $hundredths) => __('discounts.percent', ['value' => Display::number(rtrim(rtrim(Num::format($hundredths, 2), '0'), '.') ?: '0')]);
    $lim = fn (?float $limit) => $limit === null ? '—' : __('discounts.percent', ['value' => Display::number(rtrim(rtrim(number_format($limit, 2, '.', ''), '0'), '.') ?: '0')]);
@endphp
<x-layouts.panel :title="__('discounts.title')">
    <h1 class="text-xl sm:text-2xl font-semibold mb-1">{{ __('discounts.title') }}</h1>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('discounts.intro') }}</p>

    <form method="GET" action="{{ route('panel.discounts.index') }}" class="card grid gap-3 sm:grid-cols-4 items-end mb-4">
        <x-form.date name="from" :label="__('discounts.from')" :value="$from" />
        <x-form.date name="to" :label="__('discounts.to')" :value="$to" />
        <x-form.select name="user" :label="__('discounts.person')" :value="$userId" :options="['' => __('discounts.all_people')] + $people" />
        <button type="submit" class="btn-primary">{{ __('discounts.show') }}</button>
    </form>

    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 mb-4">
        <div class="card !p-4"><p class="text-xs text-gray-500">{{ __('discounts.sales_count') }}</p><p class="text-lg font-semibold">{{ Display::number($totals['sales']) }}</p></div>
        <div class="card !p-4"><p class="text-xs text-gray-500">{{ __('discounts.discounted_count') }}</p><p class="text-lg font-semibold">{{ Display::number($totals['discounted']) }}</p></div>
        <div class="card !p-4"><p class="text-xs text-gray-500">{{ __('discounts.discount_total') }}</p><p class="text-lg font-semibold">{{ Money::show($totals['discount']) }}</p></div>
        <div class="card !p-4"><p class="text-xs text-gray-500">{{ __('discounts.discount_percent') }}</p><p class="text-lg font-semibold">{{ $pct($totals['percent']) }}</p></div>
    </div>

    @if ($byPerson !== [])
        <section class="card mb-4" aria-labelledby="by-person">
            <h2 id="by-person" class="font-semibold mb-2">{{ __('discounts.by_person') }}</h2>
            <ul class="sm:hidden divide-y divide-gray-100">
                @foreach ($byPerson as $p)
                    @php $over = $p['limit'] !== null && $p['highest'] > (int) round($p['limit'] * 100); @endphp
                    <li class="py-2 text-sm">
                        <p class="flex justify-between gap-2"><span class="font-medium">{{ $p['name'] }}</span><span class="font-semibold">{{ Money::show($p['discount']) }}</span></p>
                        <p class="text-xs text-gray-500">{{ __('discounts.cols.sales') }} {{ Display::number($p['sales']) }} · {{ $pct($p['percent']) }} · {{ __('discounts.highest') }} {{ $pct($p['highest']) }} · {{ __('discounts.limit') }} {{ $lim($p['limit']) }}</p>
                        @if ($over)<p class="text-xs text-amber-700">{{ __('discounts.over_limit') }}</p>@endif
                    </li>
                @endforeach
            </ul>
            <div class="hidden sm:block overflow-x-auto">
                <table class="table">
                    <thead>
                        <tr>
                            <th>{{ __('discounts.cols.by') }}</th>
                            <th class="text-right">{{ __('discounts.cols.sales') }}</th>
                            <th class="text-right">{{ __('discounts.cols.discount') }}</th>
                            <th class="text-right">{{ __('discounts.cols.percent') }}</th>
                            <th class="text-right">{{ __('discounts.highest') }}</th>
                            <th class="text-right">{{ __('discounts.limit') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($byPerson as $p)
                            @php $over = $p['limit'] !== null && $p['highest'] > (int) round($p['limit'] * 100); @endphp
                            <tr>
                                <td>{{ $p['name'] }}</td>
                                <td class="text-right">{{ Display::number($p['sales']) }}</td>
                                <td class="text-right whitespace-nowrap">{{ Money::show($p['discount']) }}</td>
                                <td class="text-right">{{ $pct($p['percent']) }}</td>
                                <td @class(['text-right', 'text-amber-700 font-medium' => $over]) @if ($over) title="{{ __('discounts.over_limit') }}" @endif>{{ $pct($p['highest']) }}</td>
                                <td class="text-right">{{ $lim($p['limit']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    <section aria-labelledby="sales-list">
        <h2 id="sales-list" class="font-semibold mb-2">{{ __('discounts.sales_list') }}</h2>
        @if ($sales->isEmpty())
            <p class="card text-gray-600">{{ __('discounts.empty') }}</p>
        @else
            <ul class="sm:hidden space-y-3">
                @foreach ($sales as $sale)
                    <li>
                        <a href="{{ route('panel.sales.show', $sale) }}" class="card !p-4 block">
                            <div class="flex items-start justify-between gap-2">
                                <span class="font-semibold">{{ $sale->number }}</span>
                                <span class="text-sm font-semibold">{{ Money::show((int) $sale->discount_paisa) }}</span>
                            </div>
                            <p class="text-xs text-gray-500 mt-1">{{ Display::date($sale->voucher_date) }} · {{ $sale->party?->name ?? __('discounts.cash_buyer') }} · {{ $people[$sale->created_by] ?? '—' }}</p>
                            <p class="text-xs mt-1">{{ __('discounts.cols.subtotal') }} {{ Money::show((int) $sale->subtotal_paisa) }} · {{ $pct(\App\Modules\Discounts\Support\DiscountInput::percentHundredths((int) $sale->discount_paisa, (int) $sale->subtotal_paisa)) }}</p>
                        </a>
                    </li>
                @endforeach
            </ul>
            <div class="hidden sm:block card overflow-x-auto p-0">
                <table class="table">
                    <thead>
                        <tr>
                            <th>{{ __('discounts.cols.number') }}</th>
                            <th>{{ __('discounts.cols.date') }}</th>
                            <th>{{ __('discounts.cols.party') }}</th>
                            <th>{{ __('discounts.cols.by') }}</th>
                            <th class="text-right">{{ __('discounts.cols.subtotal') }}</th>
                            <th class="text-right">{{ __('discounts.cols.discount') }}</th>
                            <th class="text-right">{{ __('discounts.cols.percent') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($sales as $sale)
                            <tr>
                                <td><a href="{{ route('panel.sales.show', $sale) }}" class="font-medium hover:underline">{{ $sale->number }}</a></td>
                                <td class="whitespace-nowrap">{{ Display::date($sale->voucher_date) }}</td>
                                <td>{{ $sale->party?->name ?? __('discounts.cash_buyer') }}</td>
                                <td>{{ $people[$sale->created_by] ?? '—' }}</td>
                                <td class="text-right whitespace-nowrap">{{ Money::show((int) $sale->subtotal_paisa) }}</td>
                                <td class="text-right whitespace-nowrap">{{ Money::show((int) $sale->discount_paisa) }}</td>
                                <td class="text-right">{{ $pct(\App\Modules\Discounts\Support\DiscountInput::percentHundredths((int) $sale->discount_paisa, (int) $sale->subtotal_paisa)) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $sales->links() }}</div>
        @endif
    </section>
</x-layouts.panel>
