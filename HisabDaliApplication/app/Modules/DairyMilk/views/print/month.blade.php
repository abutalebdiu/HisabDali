{{-- M58.02 Milk of a month, cows by day, A4 across. Needs $layout, $title, $days, $rows, $litre, $went, $left, $month. Added by hand (batch 35). --}}
@extends('print_templates::layouts.sheet')
@php use App\Support\Display; $q = fn ($v) => $v === null ? '' : Display::quantity($v); @endphp
@section('head')<style>
    @page { size: A4 landscape; margin: 8mm; } .paper-a4 .page { width: 297mm; min-height: 210mm; padding: 10mm; }
    .paper-a4 table.grid th, .paper-a4 table.grid td { font-size: 9.5px; padding: 2px 1px; text-align: center; } .paper-a4 table.grid .who { text-align: left; font-size: 12px; white-space: nowrap; padding: 2px 4px; } .paper-a4 table.grid .sum { font-size: 11px; font-weight: 600; padding: 2px 3px; }
</style>@endsection
@section('tools')<a class="alt" href="{{ route('panel.dairy_milk.month', ['month' => $month]) }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('body')
    @if ($rows === [])<p>{{ __('dairy_milk.month.none') }}</p>
    @else
        <table class="grid"><thead><tr><th class="who">{{ __('dairy_milk.cow') }}</th>@foreach ($days as $d => $info)<th>{{ Display::number((int) substr($d, 8)) }}</th>@endforeach<th class="sum">{{ __('dairy_milk.month.litre') }}</th><th class="sum">{{ __('dairy_milk.month.average') }}</th></tr></thead>
            <tbody>@foreach ($rows as $row)<tr><td class="who">{{ $row['cow']->asset->name }}</td>@foreach ($days as $d => $info)<td>{{ $q($row['cells'][$d] ?? null) }}</td>@endforeach<td class="sum">{{ $q($row['litre']) }}</td><td class="sum">{{ $q($row['average']) }}</td></tr>@endforeach
                <tr><td class="who"><strong>{{ __('dairy_milk.month.total') }}</strong></td>@foreach ($days as $info)<td>{{ $info['cows'] > 0 ? $q($info['litre']) : '' }}</td>@endforeach<td class="sum">{{ $q($litre) }}</td><td></td></tr></tbody></table>
        <p>@foreach (array_filter(['sold' => $went['sold'], 'home' => $went['home'] + $went['at_home'], 'calf' => $went['calf'], 'spoiled' => $went['spoiled'], 'given' => $went['given'], 'kept' => $went['kept'], 'left' => max(0, $left)]) as $k => $v){{ __('dairy_milk.went.'.$k) }}: {{ __('dairy_milk.litre', ['n' => $q($v)]) }}@if (! $loop->last) · @endif @endforeach</p>
        <p class="muted">{{ __('dairy_milk.month.help') }}</p>
    @endif
@endsection
