{{-- M85.03 An empty sheet for the man at the pond, A4. Needs $layout, $title, $batch, $alive, $weights, $days. Added by hand (batch 47). --}}
@extends('print_templates::layouts.sheet')
@php use App\Modules\FishDaily\Support\FishBook; use App\Modules\FishDaily\Support\Ponds; use App\Support\Display; $w = fn (string $k, array $v = []) => __('fish_daily.blank.'.$k, $v); $cols = ['feed_am', 'feed_pm', 'dead', 'look', 'care', 'note', 'sign']; @endphp
@section('head')<style>.paper-a4 table.grid td { height: 7mm; } .paper-a4 table.grid th, .paper-a4 table.grid td { font-size: 11px; } .paper-a4 .page { padding: 10mm; }</style>@endsection
@section('tools')<a class="alt" href="{{ route('panel.fish_daily.index') }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('body')
    <p>{{ $w('sub', ['name' => Ponds::name($batch), 'start' => Display::date($days[0]), 'n' => Display::number($alive)]) }} {{ FishBook::weightText($weights) }}</p>
    <table class="grid"><thead><tr><th>{{ $w('day') }}</th>@foreach ($cols as $c)<th>{{ $w($c) }}</th>@endforeach</tr></thead>
        <tbody>@foreach ($days as $d)<tr><td style="white-space: nowrap">{{ Display::date($d) }}</td>@foreach ($cols as $c)<td></td>@endforeach</tr>@endforeach</tbody></table>
    <p class="muted">{{ $w('foot') }}</p>
@endsection
