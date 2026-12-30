{{-- M84.01 All work done on a vehicle, on paper for its customer of today: no name of an earlier owner, sums only with $sums. Needs $layout, $title, $docNumber, $docDate, $garageVehicle, $rows, $sums. Added by hand (batch 47). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\PrintTemplates\Support\PrintLayout;
    $l = $layout['language']; $t = fn (string $key) => __('garage_vehicles.paper.'.$key, [], $l); $n = fn ($v) => PrintLayout::num($layout, $v);
@endphp
@section('tools')<a class="alt" href="{{ route('panel.garage_vehicles.show', $garageVehicle) }}">{{ $garageVehicle->label() }}</a>@endsection
@section('body')
    <p style="font-weight:700;font-size:1.2em;margin:2px 0">{{ $garageVehicle->paperLabel($l) }}</p>
    <p>{{ $garageVehicle->about($l) }}</p>
    @if ($rows === [])<p>{{ $t('none') }}</p>
    @else<table><thead><tr><th style="text-align:left">{{ $t('day') }}</th><th style="text-align:left">{{ $t('km') }}</th><th style="text-align:left">{{ $t('problems') }}</th><th style="text-align:left">{{ $t('work') }}</th><th style="text-align:left">{{ $t('parts') }}</th>@if ($sums)<th style="text-align:right">{{ $t('sum') }}</th>@endif</tr></thead>
        <tbody>@foreach ($rows as $row)<tr><td>{{ $n($row['job']->taken_at->setTimezone('Asia/Dhaka')->format('d-m-Y')) }}<br>{{ $t('card') }} {{ $n($row['job']->serial) }}</td><td>{{ $row['job']->km === null ? '' : $n(number_format($row['job']->km)) }}</td><td>{{ $row['job']->problems->pluck('words')->implode(', ') }}</td><td>{{ implode(', ', $row['work']) }}</td><td>{{ implode(', ', $row['parts']) }}</td>@if ($sums)<td style="text-align:right">{{ $row['sum'] === null ? '' : PrintLayout::money($layout, $row['sum']) }}</td>@endif</tr>@endforeach</tbody></table>@endif
@endsection
