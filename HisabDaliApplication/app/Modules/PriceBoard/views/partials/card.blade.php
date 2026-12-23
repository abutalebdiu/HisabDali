{{-- M29.02 One thing of the board. Needs $r (Support\BoardRow), $place, $keep. Added by hand (batch 25). --}}
@php use App\Modules\MarketPrices\Support\PriceUnits; use App\Modules\PriceBoard\Support\BoardReport; use App\Modules\PriceBoard\Support\Words; @endphp
<li class="card !p-3">
    <a href="{{ route('panel.market_prices.show', ['subject' => $r->subject] + $keep) }}" class="block">
        <span class="flex items-baseline justify-between gap-2"><strong class="min-w-0 break-words">{{ $r->subject->label() }}</strong>@if ($r->now)<span class="shrink-0 text-xs text-gray-500">{{ Words::age($r->now->ageDays) }}</span>@endif</span>
        @if ($r->now)
            <span class="mt-0.5 block text-lg font-semibold text-gray-900">{{ PriceUnits::range($r->now->low, $r->now->high, $r->unit) }}</span>
            <span class="block text-xs text-gray-500">{{ __('market_prices.kinds.'.$r->now->kind) }} · {{ $place->areaName($r->now->area) }} · {{ BoardReport::who($r->now->checked) }}</span>
        @else
            <span class="mt-0.5 block text-sm text-gray-600">{{ __('price_board.no_price') }}</span>
        @endif
    </a>
    @if ($r->now)<div class="mt-1">@include('price_board::partials.changes', ['changes' => $r->changes, 'unit' => $r->unit, 'backs' => [1, 7, 30], 'long' => false])</div>@endif
</li>
