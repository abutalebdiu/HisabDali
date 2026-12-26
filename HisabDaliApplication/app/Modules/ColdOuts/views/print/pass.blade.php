{{-- M61.03 Receipt and gate pass of sacks that went out. No mobile and no address of the farmer. Needs $layout, $title, $docNumber, $docDate, $out, $paper, $bill, $money. Added by hand (batch 37). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\PrintTemplates\Support\PrintLayout;
    $lang = $layout['language']; $s = fn (string $key, array $with = []) => __('cold_outs.pass.'.$key, $with, $lang); $n = fn ($v) => PrintLayout::num($layout, $v);
@endphp
@section('tools')
    <a class="alt" href="{{ route('panel.cold_outs.pass', $paper === 'a5' ? $out : [$out, 'paper' => 'a5']) }}">{{ __('cold_outs.pass.'.($paper === 'a5' ? 'small' : 'a5')) }}</a>
    <a class="alt" href="{{ route('panel.cold_outs.show', $out) }}">{{ __('ui.back_to_list') }}</a>
@endsection
@section('stamp')@unless ($out->stands())<div class="stamp">{{ $s('undone') }}</div>@endunless @endsection
@section('body')
    <p style="margin:2px 0">{{ $s('farmer') }}: <strong>{{ $out->party?->name }}</strong></p>
    <p style="margin:2px 0">{{ $s('taken_by') }}: {{ $out->taken_by ?: __('cold_outs.self', [], $lang) }}</p>
    <table class="grid">
        <thead><tr><th>{{ $s('slip') }}</th><th>{{ $s('goods') }}</th><th class="num">{{ $s('sacks') }}</th></tr></thead>
        <tbody>@foreach ($out->lines as $line)<tr><td>{{ $n($line->lot->slip_no) }}</td><td>{{ $line->lot->goodsLabel() }}</td><td class="num">{{ $n($line->sacks) }}</td></tr>@endforeach
            <tr class="totals big"><td colspan="2">{{ $s('all') }}</td><td class="num">{{ $n($out->sacks()) }}</td></tr></tbody>
    </table>
    @if ($bill && $money)
        <table><tr><td>{{ $s('rent') }}</td><td class="num">{{ PrintLayout::money($layout, $money['billed']) }}</td></tr><tr><td>{{ $s('paid') }}</td><td class="num">{{ PrintLayout::money($layout, $money['paid']) }}</td></tr>@if ($money['owed'] > 0)<tr class="big"><td>{{ $s('owed') }}</td><td class="num">{{ PrintLayout::money($layout, $money['owed']) }}</td></tr>@endif<tr><td>{{ $s('memo') }}</td><td class="num">{{ $n($bill->number()) }}</td></tr></table>
    @endif
    <div class="signatures"><div>{{ $s('sign_taker') }}</div><div>{{ $s('sign_storage') }}</div></div>
@endsection
