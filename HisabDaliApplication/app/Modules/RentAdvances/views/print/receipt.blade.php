{{-- M55.05 The receipt of an advance taken or given back, with a line to sign. Needs $layout, $voucher, $tenancy, $paper, $held. Added by hand (batch 34). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Models\Voucher; use App\Modules\PrintTemplates\Support\PrintLayout; use App\Modules\StaffLeaving\Support\MoneyWords;
    $lang = $layout['language']; $in = $voucher->voucher_type === 'rent_advance'; $account = $voucher->lines->first()?->account; $r = fn (string $k, array $with = []) => __('rent_advances.receipt.'.$k, $with, $lang);
@endphp
@section('tools')@foreach (['thermal80', 'a5'] as $p)@if ($p !== $paper)<a class="alt" href="{{ route('panel.rent_advances.receipt', [$voucher, 'paper' => $p]) }}">{{ $r('papers.'.$p) }}</a>@endif @endforeach @if ($tenancy)<a class="alt" href="{{ route('panel.rent_advances.show', $tenancy) }}">{{ __('rent_agreements.back') }}</a>@endif @endsection
@section('stamp')@if ($voucher->status !== Voucher::POSTED)<div class="stamp">{{ $r('undone') }}</div>@endif @endsection
@section('body')
    <table>
        <tr><td>{{ $r('tenant') }}</td><td class="num" style="white-space:normal">{{ $voucher->party?->name }}</td></tr>
        @if ($tenancy)<tr><td>{{ $r('unit') }}</td><td class="num" style="white-space:normal">{{ $tenancy->unit->fullLabel() }}</td></tr>@endif
        <tr class="totals big"><td>{{ $r('sum') }}</td><td class="num">{{ PrintLayout::money($layout, (int) $voucher->total_paisa) }}</td></tr>
        <tr><td>{{ $r('way') }}</td><td class="num" style="white-space:normal">{{ $lang === 'en' ? $account?->name_en : $account?->name_bn }}</td></tr>
        <tr class="totals"><td>{{ $r('held') }}</td><td class="num">{{ PrintLayout::money($layout, $held) }}</td></tr>
    </table>
    <p class="muted" style="margin-top:6px">{{ MoneyWords::of((int) $voucher->total_paisa, $lang) }}</p>
    @if ($in)<p>{{ $r('promise') }}</p>@endif
    <div class="signatures"><div>{{ $r('sign_owner') }}</div><div>{{ $r('sign_tenant') }}</div></div>
@endsection
