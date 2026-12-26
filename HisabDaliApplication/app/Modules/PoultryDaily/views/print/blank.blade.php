{{-- M57.02 An empty sheet to hang in the shed, A4. Needs $layout, $title, $batch, $days, $layers. Added by hand (batch 35). --}}
@extends('print_templates::layouts.sheet')
@php use App\Modules\Livestock\Support\Heads; use App\Modules\PoultryFlocks\Support\Flocks; use App\Support\Display; $w = fn (string $k, array $v = []) => __('poultry_daily.blank.'.$k, $v); $cols = array_values(array_filter(['feed_am', 'feed_pm', 'water', 'dead', $layers ? 'eggs' : null, 'weight', 'note', 'sign'])); @endphp
@section('head')<style>.paper-a4 table.grid td { height: 7mm; } .paper-a4 table.grid th, .paper-a4 table.grid td { font-size: 11px; } .paper-a4 .page { padding: 10mm; }</style>@endsection
@section('tools')<a class="alt" href="{{ route('panel.poultry_daily.show', $batch) }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('body')
    <p>{{ $w('sub', ['name' => Flocks::name($batch), 'start' => Display::date($days[0]), 'n' => Display::number(Heads::of($batch)->alive)]) }}</p>
    <table class="grid"><thead><tr><th>{{ $w('day') }}</th><th>{{ $w('age') }}</th>@foreach ($cols as $c)<th>{{ $w($c) }}</th>@endforeach</tr></thead>
        <tbody>@foreach ($days as $d)<tr><td style="white-space: nowrap">{{ Display::date($d) }}</td><td class="num">{{ Display::number(Flocks::age($batch, $d->toDateString())) }}</td>@foreach ($cols as $c)<td></td>@endforeach</tr>@endforeach</tbody></table>
    <p class="muted">{{ $w('foot') }}</p>
@endsection
