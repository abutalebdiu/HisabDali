{{-- M48.03 The pay of a month on paper, with a place to sign. Needs $layout, $title, $rows, $month. Added by hand (batch 30). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\MosquePay\Support\PayHouses;
    use App\Modules\PrintTemplates\Support\PrintLayout;
    $lang = $layout['language'];
    $w = fn (string $key) => PayHouses::say(''.$key, [], $lang);
@endphp
@section('tools')<a class="alt" href="{{ PayHouses::route('sheet', ['month' => $month]) }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('body')
    <table class="grid"><thead><tr>@foreach (['person', 'post', 'pay', 'add', 'less', 'total', 'sign'] as $c)<th>{{ $w('columns.'.$c) }}</th>@endforeach</tr></thead>
        <tbody>@forelse ($rows as $r)<tr><td>{{ $r['staff']->name() }}</td><td>{{ $r['staff']->postLabel($lang) }}</td><td class="num">{{ PrintLayout::money($layout, $r['wage']->pay_paisa) }}</td><td class="num">{{ $r['wage']->add_paisa ? PrintLayout::money($layout, $r['wage']->add_paisa) : '' }}@if ($r['wage']->add_words)<br><small>{{ $r['wage']->add_words }}</small>@endif</td><td class="num">{{ $r['wage']->less_paisa ? PrintLayout::money($layout, $r['wage']->less_paisa) : '' }}@if ($r['wage']->less_words)<br><small>{{ $r['wage']->less_words }}</small>@endif</td><td class="num"><strong>{{ PrintLayout::money($layout, $r['wage']->total_paisa) }}</strong></td><td style="min-width:32mm;height:12mm"></td></tr>
        @empty<tr><td colspan="7">{{ $w('sheet.none_written') }}</td></tr>@endforelse</tbody>
        @if ($rows !== [])<tfoot><tr><th colspan="5">{{ $w('total') }}</th><th class="num">{{ PrintLayout::money($layout, array_sum(array_map(fn ($r) => $r['wage']->total_paisa, $rows))) }}</th><th></th></tr></tfoot>@endif</table>
    <p class="muted">{{ $w('sheet.private') }}</p>
@endsection
