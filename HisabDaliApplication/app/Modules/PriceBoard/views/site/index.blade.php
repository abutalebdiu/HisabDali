{{-- M29.02 Prices for everybody (/market_prices). Needs $rows (PublicBoard::list), $district, $place, $weight. Added by hand (batch 25). --}}
@php
    use App\Modules\MarketPrices\Support\PriceBook; use App\Modules\MarketPrices\Support\PriceUnits; use App\Modules\PriceBoard\Support\Board; use App\Modules\PriceBoard\Support\BoardReport; use App\Modules\PriceBoard\Support\Words;
    $lang = app()->getLocale() === 'en' ? 'en' : 'bn'; $today = PriceBook::today(); $keep = array_filter(['district' => $district ?? 'all', 'unit' => $weight]);
@endphp
<x-layouts.site :title="__('price_board.site.title', ['place' => $place->label()])" :description="__('price_board.site.description', ['place' => $place->label()])">
    <div class="mx-auto max-w-6xl px-4 py-8">
        <h1 class="text-2xl font-bold text-gray-900 sm:text-3xl">{{ __('price_board.site.title', ['place' => $place->label()]) }}</h1>
        <p class="mt-1 max-w-2xl text-gray-600">{{ __('price_board.site.intro') }}</p>
        @include('price_board::partials.site_filters', ['here' => route('site.market_prices'), 'extra' => []])
        @if ($rows === [])
            <div class="mt-5 max-w-2xl rounded-2xl border border-dashed border-gray-300 p-6 text-gray-700"><p>{{ __('price_board.site.none', ['place' => $place->label()]) }}</p><p class="mt-1 text-sm text-gray-600">{{ __('price_board.site.none_help') }}</p>@guest<a href="{{ route('register') }}" class="btn-primary mt-3">{{ __('price_board.site.join') }}</a>@endguest</div>
        @else
            <ul class="mt-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($rows as $r)
                    @php $unit = $weight !== null && in_array($r['unit'], Board::WEIGHTS, true) ? $weight : $r['unit']; $w = Words::change($r['week'], $unit); @endphp
                    <li class="card !p-3">
                        <a href="{{ route('site.market_price', ['subject' => $r['key']] + $keep) }}" class="block">
                            <span class="flex items-baseline justify-between gap-2"><strong class="min-w-0 break-words">{{ $r[$lang] }}</strong><span class="shrink-0 text-xs text-gray-500">{{ Words::age((int) abs(\Illuminate\Support\Carbon::parse($r['day'])->diffInDays($today))) }}</span></span>
                            <span class="mt-0.5 block text-lg font-semibold text-gray-900">{{ PriceUnits::range($r['low'], $r['high'], $unit) }}</span>
                            <span class="block text-xs text-gray-500">{{ __('market_prices.kinds.'.$r['kind']) }} · {{ $place->areaName($r['area']) }} · {{ BoardReport::who($r['checked']) }}</span>
                            @if ($w)<span class="mt-0.5 block text-sm text-gray-700"><span class="text-gray-500">{{ __('price_board.site.week') }}:</span> <span aria-hidden="true">{{ $w['arrow'] }}</span> {{ $w['text'] }}</span>@endif
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
        <p class="mt-6 max-w-2xl text-sm text-gray-500">{{ __('price_board.site.disclaimer') }}</p>
    </div>
</x-layouts.site>
