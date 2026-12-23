{{-- M29.02 The table under the picture: newest day first, the older ones behind a fold. Needs $list (days of a trend), $unit. Added by hand (batch 25). --}}
@php use App\Modules\MarketPrices\Support\PriceUnits; use App\Modules\PriceBoard\Support\BoardReport; use App\Modules\PriceBoard\Support\Words; use App\Support\Display; $parts = array_chunk(array_reverse($list), 7); $first = array_shift($parts) ?? []; $rest = array_merge(...$parts); @endphp
@foreach (array_filter([$first, $rest]) as $n => $part)
    @if ($n === 1)<details class="mt-2"><summary class="cursor-pointer py-1 text-sm text-emerald-700">{{ __('price_board.show.table_more', ['count' => Display::number(count($part))]) }}</summary>@endif
    <table class="table">
        <thead><tr><th scope="col" class="!px-2">{{ __('price_board.show.day') }}</th><th scope="col" class="!px-2">{{ __('price_board.show.range') }}</th><th scope="col" class="!px-2">{{ __('price_board.middle') }}</th><th scope="col" class="!px-2 max-sm:hidden">{{ __('price_board.show.told_by') }}</th></tr></thead>
        <tbody>
            @foreach ($part as $d)
                <tr><td class="whitespace-nowrap !px-2">{{ Words::day($d['day'], true) }}</td><td class="!px-2">{{ PriceUnits::money($d['low'], $unit) }}@if ($d['high'] !== $d['low']) – {{ PriceUnits::money($d['high'], $unit) }}@endif</td><td class="!px-2 font-medium">{{ PriceUnits::money($d['middle'], $unit) }}</td><td class="!px-2 max-sm:hidden">{{ BoardReport::who($d['checked']) }}</td></tr>
            @endforeach
        </tbody>
    </table>
    @if ($n === 1)</details>@endif
@endforeach
