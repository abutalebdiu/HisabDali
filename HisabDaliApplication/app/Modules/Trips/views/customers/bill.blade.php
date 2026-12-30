{{-- M39.04 One bill for several loads of a customer, on the business's own print sheet. Needs $layout, $title, $docNumber, $docDate, $party, $loads (with money), $sums, $paper, $papers, $ticked. Added by hand (batch 24). --}}
@extends('print_templates::layouts.sheet')

@php
    use App\Modules\PrintTemplates\Support\PrintLayout; use App\Modules\Vehicles\Support\Vehicles;
    $lang = $layout['language']; $small = $paper === 'thermal80';
    $t = fn (string $key, array $replace = []) => __('trips.'.$key, $replace, $lang);
    $money = fn (int $paisa) => PrintLayout::money($layout, $paisa);
    $weight = fn ($l) => ($v = $l->weigh_by === 'unloaded' ? $l->weight_unloaded : $l->weight_loaded) === null ? '' : PrintLayout::num($layout, rtrim(rtrim((string) $v, '0'), '.')).' '.$t('weight_units.'.($l->weight_unit ?? 'ton'));
    $vehicle = fn ($l) => PrintLayout::code($layout, Vehicles::regOf($l->trip->asset) ?? (string) $l->trip->asset->name);
@endphp

@section('tools')
    @foreach ($papers as $p)
        @if ($p !== $paper)<a class="alt" href="{{ route('panel.trips.bill', array_filter([$party, 'loads' => $ticked, 'paper' => $p])) }}">{{ $t('papers.'.$p) }}</a>@endif
    @endforeach
    <a class="alt" href="{{ route('panel.trips.customer', $party) }}">{{ $party->name }}</a>
@endsection

@section('body')
    <p><strong>{{ $t('challan.customer') }}:</strong> {{ $party->name }}</p>
    @if ($small)
        <table>
            @foreach ($loads as $l)
                <tr><td>{{ PrintLayout::date($layout, $l->trip->from_on) }} {{ $l->from_place }} → {{ $l->to_place }}<br><span class="muted">{{ $vehicle($l) }}, {{ PrintLayout::num($layout, $l->challan_no) }}@if ($l->goods), {{ $l->goods }}@endif</span></td><td class="num">{{ $money($l->money['freight']) }}</td></tr>
            @endforeach
        </table>
    @else
        <table class="grid">
            <thead><tr><th>{{ $t('fields.day') }}</th><th>{{ $t('fields.challan_no') }}</th><th>{{ $t('challan.vehicle') }}</th><th>{{ $t('cols.route') }}</th><th>{{ $t('fields.goods') }}</th><th class="num">{{ $t('weight') }}</th><th class="num">{{ $t('fields.rate') }}</th><th class="num">{{ $t('cols.freight') }}</th></tr></thead>
            <tbody>
                @foreach ($loads as $l)
                    <tr><td>{{ PrintLayout::date($layout, $l->trip->from_on) }}</td><td>{{ PrintLayout::num($layout, $l->challan_no) }}</td><td>{{ $vehicle($l) }}</td><td>{{ $l->from_place }} → {{ $l->to_place }}</td><td>{{ $l->goods }}</td><td class="num">{{ $weight($l) }}</td><td class="num">{{ $l->isFixed() ? '' : $money($l->rate_paisa) }}</td><td class="num">{{ $money($l->money['freight']) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif
    <table>
        <tr class="totals"><td>{{ $t('bill.sum') }}</td><td class="num">{{ $money($sums['freight']) }}</td></tr>
        @if ($sums['reduced'] > 0)<tr><td>{{ $t('reduced') }}</td><td class="num">-{{ $money($sums['reduced']) }}</td></tr>@endif
        @if ($sums['paid'] !== 0)<tr><td>{{ $t('paid') }}</td><td class="num">{{ $money($sums['paid']) }}</td></tr>@endif
        <tr class="totals big"><td>{{ $t($sums['owed'] < 0 ? 'bill.ahead' : 'bill.owed') }}</td><td class="num">{{ $money(abs($sums['owed'])) }}</td></tr>
    </table>
@endsection
