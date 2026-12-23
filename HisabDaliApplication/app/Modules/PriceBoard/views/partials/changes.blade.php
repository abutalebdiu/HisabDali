{{-- M29.02 How a price moved against so many days before. Needs $changes (PriceBook::changes of one thing), $unit, $backs (days back), $long (say what it was). Added by hand (batch 25). --}}
@php use App\Modules\MarketPrices\Support\PriceUnits; use App\Modules\PriceBoard\Support\Words; @endphp
<ul class="space-y-0.5 text-sm text-gray-700">
    @foreach ($backs as $back)
        @php $c = $changes[$back] ?? null; $w = Words::change($c, $unit); @endphp
        @continue ($w === null && ! $long)
        <li>
            <span class="text-gray-500">{{ __('price_board.back.'.$back) }}:</span>
            @if ($w === null){{ __('price_board.change.none') }}
            @else<span class="whitespace-nowrap font-medium"><span aria-hidden="true">{{ $w['arrow'] }}</span> {{ $w['text'] }}</span>@if ($long) <span class="text-xs text-gray-500">({{ __('price_board.then', ['day' => Words::day($c['day']), 'price' => PriceUnits::money($c['was'], $unit)]) }})</span>@endif
            @endif
        </li>
    @endforeach
</ul>
