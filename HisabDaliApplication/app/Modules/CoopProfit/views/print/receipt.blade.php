{{-- M49.05 The receipt of shared profit given, A5 or a small slip. Needs what PayoutController::receipt gives. Added by hand (batch 31). --}}
@extends('print_templates::layouts.sheet')
@php use App\Modules\CoopProfit\Support\Payouts; use App\Modules\PrintTemplates\Support\PrintLayout; use App\Modules\StaffLeaving\Support\MoneyWords; $lang = $layout['language']; $s = fn (string $k) => __('coop_profit.receipt.'.$k, [], $lang); @endphp
@section('tools')<a class="alt" href="{{ route('panel.coop_profit.receipt', [$voucher, 'paper' => $paper === 'a5' ? 'thermal80' : 'a5']) }}">{{ $paper === 'a5' ? '80 mm' : 'A5' }}</a><a class="alt" href="{{ route('panel.coop_profit.given') }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('stamp')@if (! $voucher->isPosted())<div class="stamp">{{ $s('undone') }}</div>@endif @endsection
@section('body')
    <table>
        <tr><td>{{ $s('to') }}</td><td class="num" style="white-space:normal">{{ $voucher->party?->name ?? __('coop_profit.given.fund', [], $lang) }}</td></tr>
        @if ($number)<tr><td>{{ $s('number') }}</td><td class="num">{{ PrintLayout::num($layout, $number) }}</td></tr>@endif
        <tr class="totals big"><td>{{ $s('sum') }}</td><td class="num">{{ PrintLayout::money($layout, (int) $voucher->total_paisa) }}</td></tr>
        <tr><td>{{ $s('way') }}</td><td class="num" style="white-space:normal">{{ Payouts::way($voucher, $lang) }}</td></tr>
        @if ($voucher->notes)<tr><td>{{ $s('note') }}</td><td class="num" style="white-space:normal">{{ $voucher->notes }}</td></tr>@endif
        <tr class="totals"><td>{{ $s($voucher->party ? 'left' : 'fund_left') }}</td><td class="num">{{ PrintLayout::money($layout, max(0, $left)) }}</td></tr>
    </table>
    <p class="muted" style="margin-top:6px">{{ MoneyWords::of((int) $voucher->total_paisa, $lang) }}</p>
    <div class="signatures"><div>{{ $s('got') }}</div><div>{{ $s('gave') }}</div></div>
@endsection
