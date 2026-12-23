{{-- M29.02 The price of one thing for everybody (/market_prices/{key}). Needs $one (PublicBoard::one), $name, $district, $place, $days, $weight, $unit, $join, $chart. Added by hand (batch 25). --}}
@php
    use App\Modules\MarketPrices\Support\PriceBook; use App\Modules\MarketPrices\Support\PriceUnits; use App\Modules\PriceBoard\Support\BoardReport; use App\Modules\PriceBoard\Support\Trend; use App\Modules\PriceBoard\Support\Words; use App\Support\Display; use Illuminate\Support\Carbon;
    $lang = app()->getLocale() === 'en' ? 'en' : 'bn'; $now = $one['now']; $today = PriceBook::today(); $age = fn (string $day) => Words::age((int) abs(Carbon::parse($day)->diffInDays($today)));
    $keep = array_filter(['district' => $district ?? 'all', 'unit' => $weight]); $here = route('site.market_price', $one['subject']['key']);
    $description = $now === null ? __('price_board.site.show_description_none', ['name' => $name, 'place' => $place->label()]) : __('price_board.site.show_description', ['name' => $name, 'place' => $place->label(), 'price' => PriceUnits::range($now['low'], $now['high'], $unit)]);
@endphp
<x-layouts.site :title="__('price_board.site.show_title', ['name' => $name, 'place' => $place->label()])" :description="$description">
    <div class="mx-auto max-w-3xl px-4 py-8">
        <p class="text-sm"><a href="{{ route('site.market_prices', $keep) }}" class="text-emerald-700 hover:underline">← {{ __('price_board.site.all_list') }}</a></p>
        <h1 class="mt-1 text-2xl font-bold text-gray-900 sm:text-3xl">{{ __('price_board.site.show_title', ['name' => $name, 'place' => $place->label()]) }}</h1>
        @include('price_board::partials.site_filters', ['extra' => array_filter(['days' => $days === Trend::DAYS[0] ? null : $days])])
        @if ($now === null)
            <p class="card mt-5 text-gray-700">{{ __('price_board.no_price') }}</p>
        @else
            <section class="card mt-5">
                <p class="text-2xl font-semibold">{{ PriceUnits::range($now['low'], $now['high'], $unit) }}</p>
                <p class="mb-2 text-sm text-gray-600">{{ __('market_prices.kinds.'.$now['kind']) }} · {{ $age($now['day']) }} · {{ $place->areaName($now['area']) }} · {{ __('price_board.markets_count', ['count' => Display::number($now['markets'])]) }} · {{ BoardReport::who($now['checked']) }}</p>
                @include('price_board::partials.changes', ['changes' => $one['changes'], 'backs' => [1, 7, 30], 'long' => true])
            </section>
            <section class="card mt-4">
                <h2 class="font-semibold">{{ __('price_board.show.trend') }}</h2>
                <div class="my-2 flex flex-wrap gap-2">@foreach (Trend::DAYS as $d)<a href="{{ $here.'?'.http_build_query($keep + ['days' => $d]) }}" @class(['rounded-full border px-3 py-1.5 text-sm', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $days === $d, 'border-gray-200 text-gray-700' => $days !== $d]) @if ($days === $d) aria-current="true" @endif>{{ __('price_board.show.days.'.$d) }}</a>@endforeach</div>
                @if ($chart === null)<p class="text-sm text-gray-600">{{ __('price_board.show.trend_none') }}</p>
                @else
                    @include('price_board::partials.chart', ['label' => __('price_board.show.chart', ['name' => $name, 'from' => Words::day($one['from'], true), 'to' => Words::day($one['to'], true), 'unit' => PriceUnits::label($unit, true),
                        'low' => PriceUnits::money(min(array_column($one['days'], 'low')), $unit), 'high' => PriceUnits::money(max(array_column($one['days'], 'high')), $unit)])])
                    <p class="mb-3 text-xs text-gray-500">{{ __('price_board.show.chart_help', ['days' => Display::number($join)]) }}</p>
                    @include('price_board::partials.days', ['list' => $one['days']])
                @endif
            </section>
            @if ($one['markets'] !== [])
                <section class="card mt-4">
                    <h2 class="font-semibold">{{ __('price_board.show.markets') }}</h2>
                    <ul class="divide-y divide-gray-100">@foreach ($one['markets'] as $m)<li class="flex flex-wrap items-baseline justify-between gap-x-3 py-2"><span><span class="font-medium">{{ $m[$lang] }}</span> <span class="text-xs text-gray-500">{{ $m['place_'.$lang] }} · {{ $age($m['day']) }} · {{ BoardReport::who($m['checked']) }}</span></span><span class="font-medium">{{ PriceUnits::range($m['low'], $m['high'], $unit) }}</span></li>@endforeach</ul>
                </section>
            @endif
        @endif
        <p class="mt-6 text-sm text-gray-500">{{ __('price_board.site.disclaimer') }}</p>
    </div>
</x-layouts.site>
