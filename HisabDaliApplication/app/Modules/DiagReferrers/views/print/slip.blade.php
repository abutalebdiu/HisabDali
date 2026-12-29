{{-- M77.03 The slip of money given to a referring doctor: name, day and sum. Needs $layout, $title, $pay. Added by hand (batch 45). --}}
@extends('print_templates::layouts.sheet')
@php use App\Modules\PrintTemplates\Support\PrintLayout; use App\Modules\StaffLeaving\Support\MoneyWords; $lang = $layout['language']; $layout['show_signature'] = false; $w = fn (string $k) => __('diag_referrers.slip.'.$k, [], $lang); @endphp
@section('tools')<a class="alt" href="{{ route('panel.diag_referrers.show', $pay->referrer_id) }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('stamp')@if (! $pay->stands())<div class="stamp">{{ __('diag_referrers.undone', [], $lang) }}</div>@endif @endsection
@section('body')
    <table><tr><td>{{ $w('name') }}</td><td class="num"><strong>{{ $pay->referrer->name }}</strong></td></tr><tr class="totals big"><td>{{ $w('sum') }}</td><td class="num">{{ PrintLayout::money($layout, $pay->paisa) }}</td></tr></table>
    <p class="muted" style="margin-top:6px">{{ MoneyWords::of($pay->paisa, $lang) }}</p>
    <div class="signatures"><div>{{ $w('got') }}</div><div>{{ $w('gave') }}</div></div>
@endsection
