{{-- M54.02 Meals of a month, members by day, A4 across. Needs $layout, $title, $days, $rows, $units, $month. Added by hand (batch 33). --}}
@extends('print_templates::layouts.sheet')
@php use App\Modules\MessMeals\Support\MealWords; use App\Support\Display; $w = fn (string $k, array $v = []) => __('mess_meals.grid.'.$k, $v); @endphp
@section('head')<style>
    @page { size: A4 landscape; margin: 8mm; } .paper-a4 .page { width: 297mm; min-height: 210mm; padding: 10mm; }
    .paper-a4 table.grid th, .paper-a4 table.grid td { font-size: 10px; padding: 2px 1px; text-align: center; } .paper-a4 table.grid .who { text-align: left; font-size: 12px; white-space: nowrap; padding: 2px 4px; } .paper-a4 table.grid .sum { font-size: 12px; font-weight: 600; padding: 2px 3px; } .not { background: #eee; }
</style>@endsection
@section('tools')<a class="alt" href="{{ route('panel.mess_meals.month', ['month' => $month]) }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('body')
    @if ($rows === [])<p>{{ $w('none') }}</p>
    @else
        <table class="grid"><thead><tr><th class="who">{{ $w('name') }}</th>@foreach ($days as $d => $info)<th @class(['not' => ! $info['checked']])>{{ Display::number((int) substr($d, 8)) }}</th>@endforeach<th class="sum">{{ $w('own') }}</th><th class="sum">{{ $w('guest') }}</th><th class="sum">{{ $w('units') }}</th></tr></thead>
            <tbody>@foreach ($rows as $row)<tr><td class="who">{{ $row['member']->name() }}</td>@foreach ($row['cells'] as $d => $cell)<td @class(['not' => ! $days[$d]['checked']])>{{ $cell !== null && $days[$d]['checked'] ? MealWords::show($cell['units']) : '' }}</td>@endforeach<td class="sum">{{ MealWords::show($row['own']) }}</td><td class="sum">{{ MealWords::show($row['guest']) }}</td><td class="sum">{{ MealWords::show($row['units']) }}</td></tr>@endforeach
                <tr><td class="who"><strong>{{ $w('total') }}</strong></td>@foreach ($days as $info)<td @class(['not' => ! $info['checked']])>{{ $info['checked'] ? MealWords::show($info['units']) : '' }}</td>@endforeach<td class="sum">{{ MealWords::show(array_sum(array_column($rows, 'own'))) }}</td><td class="sum">{{ MealWords::show(array_sum(array_column($rows, 'guest'))) }}</td><td class="sum">{{ MealWords::show($units) }}</td></tr></tbody></table>
        @php $notYet = array_filter(array_keys($days), fn ($d) => ! $days[$d]['checked'] && ! $days[$d]['later'] && $days[$d]['units'] > 0); @endphp
        @if ($notYet !== [])<p class="muted">{{ $w('open_note', ['days' => implode(', ', array_map(fn ($d) => Display::number((int) substr($d, 8)), $notYet))]) }}</p>@endif
    @endif
@endsection
