{{-- M49.02 An empty collecting list for the paper. Needs $layout, $rows, $group, $back. Added by hand (batch 30). --}}
@extends('print_templates::layouts.sheet')
@php use App\Modules\PrintTemplates\Support\PrintLayout; $lang = $layout['language']; $s = fn (string $key, array $with = []) => __('coop_savings.paper.'.$key, $with, $lang); $sum = fn (int $p) => $p > 0 ? PrintLayout::money($layout, $p) : ''; $second = $rows->contains(fn ($r) => $r->second !== null); @endphp
@section('tools')<a class="alt" href="{{ $back }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('body')
    @if ($group)<p><strong>{{ $group }}</strong></p>@endif
    <table class="grid"><thead><tr><th>{{ $s('number') }}</th><th>{{ $s('name') }}</th><th class="num">{{ $s('ask') }}</th><th class="num">{{ $s('fine') }}</th><th style="width:22%">{{ $s('came') }}</th><th style="width:18%">{{ $s('sign') }}</th></tr></thead>
        <tbody>@forelse ($rows as $r)<tr style="height:9mm"><td>{{ $r->number ? PrintLayout::num($layout, $r->number) : '' }}</td><td>{{ $r->name }}@if ($r->ask_second > 0)<br><span class="muted">{{ $r->second['name'] }}: {{ $sum($r->ask_second) }}</span>@endif</td><td class="num">{{ $sum($r->ask) }}</td><td class="num">{{ $sum($r->fine['paisa']) }}</td><td></td><td></td></tr>@empty<tr><td colspan="6">{{ $s('nobody') }}</td></tr>@endforelse</tbody></table>
    <p style="margin-top:8px">{{ $s('total', ['n' => PrintLayout::num($layout, $rows->count()), 'sum' => PrintLayout::money($layout, (int) $rows->sum('ask') + (int) $rows->sum('ask_second'))]) }}</p>
    <div class="signatures"><div>{{ $s('collector') }}</div><div>{{ $s('treasurer') }}</div></div>
@endsection
