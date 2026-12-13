{{--
    M13.06 Profit cards for a crop cycle's own page (PG-A22, FR-M13.06-08):
    "বিক্রি" and "লাভ এ পর্যন্ত" over the cycle's whole life, the stock note
    (MSG-M13.06-03) and MSG-M13.06-16 when nothing is sold yet. Include it:

        @include('profit_loss::profit_loss.partials.cycle_card', ['cycle' => $cycle])

    Shown only to holders of core.ledger.profit.view. Added by hand.
--}}
@allowed('core.ledger.profit.view')
@php
    $plBid = (string) $cycle->business_id;
    $plFilter = ['operation_id' => $cycle->getKey()];
    $plPeriod = \App\Modules\ProfitLoss\Support\ProfitPeriod::resolve('life', firstLine: \App\Modules\ProfitLoss\Support\ProfitService::firstLine($plBid, $plFilter));
    $plTotals = \App\Modules\ProfitLoss\Support\ProfitService::totals($plBid, $plPeriod['from'], $plPeriod['to'], $plFilter);
    $plStock = \App\Modules\ProfitLoss\Support\ProfitService::stockHeld($plBid, [(string) $cycle->getKey()])[(string) $cycle->getKey()] ?? [];
@endphp
<section class="card">
    <div class="flex items-center justify-between gap-2 mb-2">
        <h2 class="font-semibold">{{ __('profit_loss.title') }}</h2>
        <a href="{{ route('panel.profit_loss.index', ['operation_id' => $cycle->getKey()]) }}" class="btn-link text-sm">{{ __('profit_loss.asset.details') }}</a>
    </div>
    <div class="grid grid-cols-2 gap-2 text-sm">
        <div><p class="text-xs text-gray-500">{{ __('profit_loss.cycle_card.sales') }}</p><p class="font-medium">{{ \App\Modules\ProfitLoss\Support\ProfitFormat::money($plTotals['income']) }}</p></div>
        <div><p class="text-xs text-gray-500">{{ __('profit_loss.cycle_card.profit_so_far') }}</p><p @class(['font-semibold', 'text-emerald-700' => $plTotals['profit'] >= 0, 'text-red-700' => $plTotals['profit'] < 0])>{{ \App\Modules\ProfitLoss\Support\ProfitFormat::money($plTotals['profit']) }}</p></div>
    </div>
    @if ($plTotals['income'] === 0)
        <p class="text-xs text-gray-600 mt-2">{{ __('profit_loss.msg.no_sales_yet') }}</p>
    @endif
    @include('profit_loss::profit_loss.partials.stock', ['items' => $plStock])
</section>
@endallowed
