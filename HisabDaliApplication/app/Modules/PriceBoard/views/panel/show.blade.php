{{-- M29.02 One thing: its price, how it moved, the markets around and the trend (/panel/market_prices/{subject}). Needs what BoardController::show gives. Added by hand (batch 25). --}}
@php
    use App\Modules\MarketPrices\Support\PriceUnits; use App\Modules\PriceBoard\Support\BoardReport; use App\Modules\PriceBoard\Support\Trend; use App\Modules\PriceBoard\Support\Words;
    use App\Modules\CoreReports\Support\Fmt; use App\Support\Display;
    $stay = $keep + array_filter(['kind' => $asked, 'days' => $days === Trend::DAYS[0] ? null : $days, 'market' => $market?->getKey()]);
    $go = fn (array $change) => route('panel.market_prices.show', ['subject' => $subject] + array_filter(array_replace($stay, $change)));
    $pill = fn (bool $on) => 'rounded-full border px-3 py-1.5 text-sm '.($on ? 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' : 'border-gray-200 bg-white text-gray-700');
@endphp
<x-layouts.panel :title="$subject->label()">
    <p class="mb-1 text-sm"><a href="{{ route('panel.market_prices.index', $keep) }}" class="btn-link !px-0">← {{ __('price_board.title') }}</a></p>
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <h1 class="text-xl font-semibold sm:text-2xl">{{ $subject->label() }}: {{ $place->label() }}</h1>
        @if ($mayTell)<a href="{{ route('panel.price_reports.create', ['subject' => $subject->getKey()]) }}" class="btn-primary">{{ __('price_board.tell') }}</a>@endif
    </div>
    @if (session('report_error'))<p class="card my-3 !py-2 text-red-700" role="alert">{{ session('report_error') }}</p>@endif

    @include('price_board::partials.filters', ['here' => route('panel.market_prices.show', $subject), 'extra' => array_filter(['kind' => $asked, 'days' => $days === Trend::DAYS[0] ? null : $days]), 'units' => count($subject->units()) === 2, 'reach' => true])

    <div class="mb-3 flex flex-wrap items-center gap-2" role="group" aria-label="{{ __('price_board.show.kind') }}">
        @foreach ($kinds as $k)<a href="{{ $go(['kind' => $k]) }}" class="{{ $pill($kind === $k) }}" @if ($kind === $k) aria-current="true" @endif>{{ __('market_prices.kinds.'.$k) }}</a>@endforeach
    </div>

    <section class="card mb-4" aria-labelledby="now-title">
        <h2 id="now-title" class="font-semibold">{{ __('price_board.show.now') }}</h2>
        @if ($now)
            <p class="mt-1 text-2xl font-semibold">{{ PriceUnits::range($now->low, $now->high, $unit) }}</p>
            <p class="text-sm text-gray-600">{{ __('price_board.middle') }} {{ PriceUnits::money($now->middle, $unit) }} · {{ Words::age($now->ageDays) }} · {{ $place->areaName($now->area) }}</p>
            <p class="text-sm text-gray-600">{{ __('price_board.markets_count', ['count' => Display::number($now->markets)]) }} · {{ BoardReport::who($now->checked) }}</p>
            <h3 class="mt-3 text-sm font-medium text-gray-600">{{ __('price_board.show.moved') }}</h3>
            @include('price_board::partials.changes', ['backs' => [1, 7, 30], 'long' => true])
        @else
            <p class="mt-1 text-sm text-gray-600">{{ __('price_board.no_price') }}@if ($mayTell) {{ __('price_board.empty') }}@endif</p>
        @endif
        <p class="mt-3 text-xs text-gray-500">{{ __('price_board.told_only') }}</p>
    </section>

    <section class="card mb-4" aria-labelledby="trend-title">
        <h2 id="trend-title" class="font-semibold">{{ __('price_board.show.trend') }}: {{ $where }}</h2>
        @if ($market)<a href="{{ $go(['market' => null]) }}" class="btn-link !px-0">{{ __('price_board.show.all_markets') }}</a>@endif
        <div class="my-2 flex flex-wrap gap-2" role="group" aria-label="{{ __('price_board.show.trend') }}">
            @foreach (Trend::DAYS as $d)<a href="{{ $go(['days' => $d]) }}" class="{{ $pill($days === $d) }}" @if ($days === $d) aria-current="true" @endif>{{ __('price_board.show.days.'.$d) }}</a>@endforeach
        </div>
        @if ($chart === null)
            <p class="text-sm text-gray-600">{{ __('price_board.show.trend_none') }}</p>
        @else
            @include('price_board::partials.chart', ['label' => __('price_board.show.chart', ['name' => $subject->label(), 'from' => Words::day($trend->from, true), 'to' => Words::day($trend->to, true), 'unit' => PriceUnits::label($unit, true),
                'low' => PriceUnits::money(min(array_column($trend->days, 'low')), $unit), 'high' => PriceUnits::money(max(array_column($trend->days, 'high')), $unit)])])
            <p class="mb-3 text-xs text-gray-500">{{ __('price_board.show.chart_help', ['days' => Display::number($join)]) }}</p>
            <h3 class="mb-1 text-sm font-medium">{{ __('price_board.show.table') }} ({{ PriceUnits::label($unit) }})</h3>
            @include('price_board::partials.days', ['list' => $trend->days])
            <div class="mt-3">@include('price_board::partials.formats', ['url' => fn (string $f) => $go(['export' => $f])])</div>
        @endif
    </section>

    @if ($trend->months !== [])
        <section class="card mb-4" aria-labelledby="years-title">
            <h2 id="years-title" class="font-semibold">{{ __('price_board.show.years') }}</h2>
            <p class="mb-1 text-xs text-gray-500">{{ __('price_board.show.years_help', ['unit' => PriceUnits::label($unit, true)]) }}</p>
            <table class="table">
                <thead><tr><th scope="col" class="!px-2">{{ __('price_board.show.month') }}</th><th scope="col" class="!px-2">{{ Display::digits((string) ($trend->year - 1)) }}</th><th scope="col" class="!px-2">{{ Display::digits((string) $trend->year) }}</th></tr></thead>
                <tbody>@foreach ($trend->months as $m)<tr><td class="!px-2">{{ trim(preg_replace('/\S+$/u', '', Fmt::month(sprintf('%d-%02d', $trend->year, $m['month'])))) }}</td><td class="!px-2">{{ $m['last'] === null ? '—' : PriceUnits::money($m['last'], $unit) }}</td><td class="!px-2">{{ $m['this'] === null ? '—' : PriceUnits::money($m['this'], $unit) }}</td></tr>@endforeach</tbody>
            </table>
        </section>
    @endif

    <section class="card mb-4" aria-labelledby="markets-title">
        <h2 id="markets-title" class="font-semibold">{{ __('price_board.show.markets') }}</h2>
        @if ($markets === [])
            <p class="mt-1 text-sm text-gray-600">{{ __('price_board.show.markets_none') }}</p>
        @else
            <p class="text-xs text-gray-500">{{ __('price_board.show.markets_help') }}</p>
            @foreach (collect($markets)->groupBy('near') as $near => $list)
                <h3 class="mt-3 text-sm font-medium text-gray-600">{{ $place->areaName($near) }}</h3>
                <ul class="divide-y divide-gray-100">
                    @foreach ($list as $m)
                        <li class="flex flex-wrap items-baseline justify-between gap-x-3 py-2">
                            <span class="min-w-0"><span class="font-medium">{{ $m->market->label() }}</span> <span class="text-xs text-gray-500">{{ $m->market->placeLabel() }}</span><br><span class="text-xs text-gray-500">{{ Words::age($m->ageDays) }} · {{ BoardReport::who($m->checked) }} · <a href="{{ $go(['market' => $m->market->getKey()]) }}#trend-title" class="text-emerald-700 hover:underline">{{ __('price_board.show.this_market') }}</a></span></span>
                            <span class="font-medium">{{ PriceUnits::range($m->low, $m->high, $unit) }}</span>
                        </li>
                    @endforeach
                </ul>
            @endforeach
        @endif
    </section>

    @if ($mayWatch && $place->own)@include('price_board::partials.watch_form')@endif
</x-layouts.panel>
