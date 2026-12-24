{{-- M49.02 The slip of savings paid back. Needs what BackController::slip gives. Added by hand (batch 30). --}}
@extends('print_templates::layouts.sheet')
@php use App\Modules\StaffLeaving\Support\MoneyWords; use App\Modules\PrintTemplates\Support\PrintLayout; $lang = $layout['language']; $s = fn (string $key) => __('coop_savings.slip.'.$key, [], $lang); @endphp
@section('tools')<a class="alt" href="{{ route('panel.coop_savings.backs') }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('stamp')@if (! $back->stands())<div class="stamp">{{ __('coop_savings.receipt.undone', [], $lang) }}</div>@endif @endsection
@section('body')
    <table>
        <tr><td>{{ $s('to') }}</td><td class="num" style="white-space:normal">{{ $back->party?->name }}</td></tr>
        <tr class="totals big"><td>{{ $s('sum') }}</td><td class="num">{{ PrintLayout::money($layout, $back->amount_paisa) }}</td></tr>
        <tr><td>{{ $s('way') }}</td><td class="num" style="white-space:normal">{{ $lang === 'en' ? $back->account?->name_en : $back->account?->name_bn }}</td></tr>
        @if ($back->note)<tr><td>{{ $s('note') }}</td><td class="num" style="white-space:normal">{{ $back->note }}</td></tr>@endif
        <tr class="totals"><td>{{ $s('left') }}</td><td class="num">{{ PrintLayout::money($layout, $balance) }}</td></tr>
    </table>
    <p class="muted" style="margin-top:6px">{{ MoneyWords::of($back->amount_paisa, $lang) }}</p>
    <div class="signatures"><div>{{ $s('got') }}</div><div>{{ $s('gave') }}</div></div>
@endsection
