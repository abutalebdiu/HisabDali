{{-- M49.05 Who has still to get shared profit, with room for a signature (A4). Needs $layout, $rows. Added by hand (batch 31). --}}
@extends('print_templates::layouts.sheet')
@php use App\Modules\PrintTemplates\Support\PrintLayout; $lang = $layout['language']; $t = fn (string $k) => __('coop_profit.'.$k, [], $lang); @endphp
@section('tools')<a class="alt" href="{{ route('panel.coop_profit.pay') }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('body')
    @if ($rows->isEmpty())<p>{{ $t('sign.none') }}</p>
    @else<table class="grid"><thead><tr><th>{{ $t('columns.number') }}</th><th>{{ $t('columns.name') }}</th><th class="num">{{ $t('sign.sum') }}</th><th style="width:18%">{{ $t('sign.got') }}</th><th style="width:26%">{{ $t('sign.sign') }}</th></tr></thead>
        <tbody>@foreach ($rows as $r)<tr style="height:11mm;page-break-inside:avoid"><td>{{ $r->number ? PrintLayout::num($layout, $r->number) : '' }}</td><td>{{ $r->party->name }}</td><td class="num">{{ PrintLayout::money($layout, $r->paisa) }}</td><td></td><td></td></tr>@endforeach</tbody>
        <tfoot><tr class="big"><td colspan="2">{{ $t('paper.total') }}</td><td class="num">{{ PrintLayout::money($layout, (int) $rows->sum('paisa')) }}</td><td></td><td></td></tr></tfoot></table>@endif
    <div class="signatures"><div>{{ $t('paper.president') }}</div><div>{{ $t('paper.secretary') }}</div><div>{{ $t('paper.treasurer') }}</div></div>
@endsection
