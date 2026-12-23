{{-- M29.02 The own crop in store at the market price now (/panel/market_prices/held). Needs $held (Support\HeldCrops::of), $costs, $months, $place, $weight. Added by hand (batch 25). --}}
@php use App\Modules\MarketPrices\Support\PriceUnits; use App\Modules\PriceBoard\Support\BoardReport; use App\Modules\PriceBoard\Support\Words; use App\Modules\Stock\Support\StockQty; use App\Modules\Stock\Support\Num; use App\Support\Display; $anyCost = false; @endphp
<x-layouts.panel :title="__('price_board.held.title')">
    <p class="mb-1 text-sm"><a href="{{ route('panel.market_prices.index') }}" class="btn-link !px-0">← {{ __('price_board.title') }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('price_board.held.title') }}</h1>
    <p class="mb-4 max-w-2xl text-sm text-gray-600">{{ __('price_board.held.intro') }}</p>
    @if ($held['rows'] === [])
        <p class="card text-sm text-gray-600">{{ __('price_board.held.none') }}</p>
    @else
        @include('price_board::partials.filters', ['here' => route('panel.market_prices.held'), 'extra' => [], 'units' => true, 'reach' => false])
        @if ($held['worth'] > 0)
            <div class="card mb-3"><p class="text-sm text-gray-600">{{ __('price_board.held.total') }}</p><p class="text-2xl font-semibold">{{ Words::taka($held['worth']) }}</p>@if ($held['unpriced'] > 0)<p class="text-xs text-gray-500">{{ __('price_board.held.unpriced', ['count' => Display::number($held['unpriced'])]) }}</p>@endif</div>
        @endif
        <ul class="grid gap-3 sm:grid-cols-2">
            @foreach ($held['rows'] as $r)
                <li class="card !p-3">
                    <p class="font-semibold">{{ $r['item']->name }}</p>
                    <p class="text-sm">{{ __('price_board.held.qty') }}: {{ StockQty::text($r['item'], Num::format($r['qty'], Num::QTY)) }}</p>
                    @if ($r['subject'] === null)<p class="text-sm text-gray-600">{{ __('price_board.held.not_listed') }}</p>
                    @elseif ($r['now'] === null)<p class="text-sm text-gray-600">{{ __('price_board.no_price') }}</p>
                    @else
                        <p class="text-sm">{{ __('price_board.held.price') }}: <a href="{{ route('panel.market_prices.show', $r['subject']) }}" class="text-emerald-700 hover:underline">{{ PriceUnits::range($r['now']->middle, $r['now']->middle, $r['unit']) }}</a></p>
                        <p class="text-xs text-gray-500">{{ __('market_prices.kinds.'.$r['now']->kind) }} · {{ $place->areaName($r['now']->area) }} · {{ Words::age($r['now']->ageDays) }} · {{ BoardReport::who($r['now']->checked) }}</p>
                        <p class="mt-1">{{ __('price_board.held.worth') }}: <strong>{{ Words::taka($r['worth']) }}</strong></p>
                    @endif
                    @if ($r['cost'] !== null)@php $anyCost = true; @endphp<p class="mt-1 text-sm text-gray-700">{{ __('price_board.held.cost_line', ['unit' => PriceUnits::label($r['unit'], true), 'cost' => PriceUnits::money($r['cost'], $r['unit'])]) }}</p>@endif
                </li>
            @endforeach
        </ul>
        @if ($anyCost)<p class="mt-3 text-xs text-gray-500">{{ __('price_board.held.cost_help', ['months' => Display::number($months)]) }}</p>@endif
    @endif
</x-layouts.panel>
