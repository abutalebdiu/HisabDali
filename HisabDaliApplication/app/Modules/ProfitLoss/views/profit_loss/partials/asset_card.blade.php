{{--
    M33.02 Profit card for an asset's own page (plot, machine, asset register):
    this fiscal year's income, expense and profit with a link to the full
    figures. Include it on a show page:

        @include('profit_loss::profit_loss.partials.asset_card', ['asset' => $plot])

    Shown only to holders of core.ledger.profit.view (FR-M33.02-11) who may see this kind of asset. Added by hand.
--}}
@allowed('core.ledger.profit.view')
@allowed(\App\Modules\ProfitLoss\Controllers\ProfitLossController::assetViewKey($asset))
@php
    $plPeriod = \App\Modules\ProfitLoss\Support\ProfitPeriod::resolve('this_fy');
    $plWear = \App\Modules\ProfitLoss\Support\ProfitService::wear((string) $asset->business_id, $plPeriod['from'], $plPeriod['to'], ['asset' => $asset]);
    $plTotals = \App\Modules\ProfitLoss\Support\ProfitService::before(\App\Modules\ProfitLoss\Support\ProfitService::totals((string) $asset->business_id, $plPeriod['from'], $plPeriod['to'], ['asset' => $asset]), $plWear);
@endphp
<section class="card">
    <div class="flex items-center justify-between gap-2 mb-2">
        <h2 class="font-semibold">{{ __('profit_loss.asset.card_title') }}</h2>
        <a href="{{ route('panel.profit_loss.asset', $asset) }}" class="btn-link text-sm">{{ __('profit_loss.asset.details') }}</a>
    </div>
    <div class="grid grid-cols-3 gap-2 text-sm">
        <div><p class="text-xs text-gray-500">{{ __('profit_loss.cards.income') }}</p><p class="font-medium">{{ \App\Support\Display::money(\App\Modules\Stock\Support\Num::taka($plTotals['income'])) }}</p></div>
        <div><p class="text-xs text-gray-500">{{ __('profit_loss.cards.expense') }}</p><p class="font-medium">{{ \App\Support\Display::money(\App\Modules\Stock\Support\Num::taka($plTotals['expense'])) }}</p></div>
        <div><p class="text-xs text-gray-500">{{ $plTotals['profit'] < 0 ? __('profit_loss.cards.loss') : __('profit_loss.cards.profit') }}</p><p @class(['font-semibold', 'text-emerald-700' => $plTotals['profit'] >= 0, 'text-red-700' => $plTotals['profit'] < 0])>{{ \App\Support\Display::money(\App\Modules\Stock\Support\Num::taka(abs($plTotals['profit']))) }}</p></div>
    </div>
    @if ($plWear['depreciation'] !== 0)<p class="mt-2 text-xs text-gray-600">{{ __('profit_loss.asset.card_wear', ['amount' => \App\Modules\ProfitLoss\Support\ProfitFormat::money($plWear['depreciation'])]) }}</p>@endif
</section>
@endallowed
@endallowed
