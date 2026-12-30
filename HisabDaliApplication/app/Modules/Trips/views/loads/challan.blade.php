{{--
    M39.04 The challan that goes with the goods, on the business's own print
    sheet: from, to, goods, weight, vehicle, driver, two lines to sign by
    hand; rate and freight only when they are asked for. No number of a
    phone but the business's own. Needs $layout, $title, $docNumber, $docDate,
    $trip, $load, $vehicle, $prices, $sum, $loadMoney, $paper, $papers. Added by
    hand (batch 24).
--}}
@extends('print_templates::layouts.sheet')

@php
    use App\Modules\PrintTemplates\Support\PrintLayout;
    $lang = $layout['language'];
    $t = fn (string $key, array $replace = []) => __('trips.'.$key, $replace, $lang);
    $money = fn (int $paisa) => PrintLayout::money($layout, $paisa);
    $weight = fn ($v) => $v === null ? '' : PrintLayout::num($layout, rtrim(rtrim((string) $v, '0'), '.')).' '.$t('weight_units.'.($load->weight_unit ?? 'ton'));
    // What stands in the books, before that what it may come to.
    $money_now = $loadMoney['posted'] ? $loadMoney['freight'] : $sum;
@endphp

@section('tools')
    <a class="alt" href="{{ route('panel.trips.loads.challan', array_filter([$trip, $load, 'paper' => $paper, 'prices' => $prices ? null : 1])) }}">{{ $t($prices ? 'challan.no_prices' : 'challan.with_prices') }}</a>
    @foreach ($papers as $p)
        @if ($p !== $paper)<a class="alt" href="{{ route('panel.trips.loads.challan', array_filter([$trip, $load, 'paper' => $p, 'prices' => $prices ? 1 : null])) }}">{{ $t('papers.'.$p) }}</a>@endif
    @endforeach
    <a class="alt" href="{{ route('panel.trips.show', $trip) }}">{{ $t('challan.back') }}</a>
@endsection

@section('body')
    <table>
        <tr><td>{{ $t('challan.trip') }}</td><td class="num">{{ PrintLayout::num($layout, $trip->code()) }}</td></tr>
        <tr><td>{{ $t('challan.customer') }}</td><td class="num" style="white-space:normal">{{ $load->party?->name }}</td></tr>
        <tr><td>{{ $t('challan.from') }}</td><td class="num" style="white-space:normal">{{ $load->from_place }}</td></tr>
        <tr><td>{{ $t('challan.to') }}</td><td class="num" style="white-space:normal">{{ $load->to_place }}</td></tr>
        <tr><td>{{ $t('challan.vehicle') }}</td><td class="num" style="white-space:normal">{{ PrintLayout::code($layout, $vehicle) }}</td></tr>
        @if ($trip->driver)<tr><td>{{ $t('challan.driver') }}</td><td class="num" style="white-space:normal">{{ $trip->driver->displayName() }}@if ($trip->helper), {{ $t('challan.helper', ['name' => $trip->helper]) }}@endif</td></tr>@endif
    </table>
    <table class="grid">
        <thead><tr><th>{{ $t('fields.goods') }}</th><th class="num">{{ $t('fields.weight_loaded') }}</th><th class="num">{{ $t('fields.weight_unloaded') }}</th></tr></thead>
        <tbody><tr><td>{{ $load->goods ?? '' }}@if ($load->note)<br><span class="muted">{{ $load->note }}</span>@endif</td><td class="num">{{ $weight($load->weight_loaded) }}</td><td class="num">{{ $weight($load->weight_unloaded) }}</td></tr></tbody>
    </table>
    @if ($prices)
        <table>
            <tr><td>{{ $t('fields.rate') }}</td><td class="num">{{ $money($load->rate_paisa) }} {{ $t('rate_units.'.$load->rate_unit) }}</td></tr>
            @if ($money_now !== null)
                <tr class="totals big"><td>{{ $t('challan.freight') }}</td><td class="num">{{ $money($money_now) }}</td></tr>
            @endif
        </table>
    @endif
    <p class="muted" style="margin-top:10px">{{ $t('challan.note') }}</p>
@endsection
