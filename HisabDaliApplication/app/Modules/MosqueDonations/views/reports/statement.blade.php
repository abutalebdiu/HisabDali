{{-- M48.02 What one person gave in a calendar year, for that person. Needs $layout, $lang, $title, $docNumber, $docDate, $party, $rows, $year, $years. Added by hand (batch 30). --}}
@extends('print_templates::layouts.sheet')
@php use App\Modules\PrintTemplates\Support\PrintLayout; use App\Modules\StaffLeaving\Support\MoneyWords; $s = fn (string $k) => __('mosque_donations.statement.'.$k, [], $lang); $sum = array_sum(array_column($rows, 'paisa')); $funds = array_filter(array_column($rows, 'fund')) !== []; @endphp
@section('tools')@foreach ($years as $one => $label)@if ($one !== $year)<a class="alt" href="{{ route('panel.mosque_donations.statement', [$party, 'year' => $one]) }}">{{ $label }}</a>@endif @endforeach @endsection
@section('body')
    <p>{{ $s('for') }}: <strong>{{ $party->name }}</strong>@if ($party->village), {{ $party->village }}@endif</p>
    @if ($rows === [])<p>{{ $s('none') }}</p>
    @else
        <table class="grid"><thead><tr><th>{{ $s('day') }}</th><th>{{ $s('number') }}</th><th>{{ $s('kind') }}</th>@if ($funds)<th>{{ $s('fund') }}</th>@endif<th class="num">{{ $s('sum') }}</th></tr></thead>
            <tbody>@foreach ($rows as $row)<tr><td>{{ PrintLayout::date($layout, $row['day']) }}</td><td>{{ PrintLayout::num($layout, $row['number']) }}</td><td>{{ $row['kind'] }}</td>@if ($funds)<td>{{ $row['fund'] ?: __('funds.general', [], $lang) }}</td>@endif<td class="num">{{ PrintLayout::money($layout, $row['paisa']) }}</td></tr>@endforeach
                <tr class="big"><td colspan="{{ $funds ? 4 : 3 }}">{{ $s('total') }}</td><td class="num">{{ PrintLayout::money($layout, $sum) }}</td></tr></tbody></table>
        <p>{{ $s('words') }}: {{ MoneyWords::of($sum, $lang) }}</p>
    @endif
@endsection
