{{-- M42.03 The receipt of a salon bill, on the sheet of the POS receipt (80 mm by default). Needs $layout, $title, $docNumber, $docDate, $bill, $withStaff, $paper, $papers, $left (packages used). Added by hand (batch 26). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\PrintTemplates\Support\PrintLayout;
    $l = $layout['language']; $t = fn (string $key, array $values = []) => __('salon_bills.'.$key, $values, $l); $r = fn (string $key, array $values = []) => __('pos.receipt.'.$key, $values, $l);
    $money = fn (int $paisa) => PrintLayout::money($layout, $paisa); $n = fn ($v) => PrintLayout::num($layout, $v);
    $paid = $bill->voucher->lines->where('line_kind', 'payment'); $due = $bill->total_paisa - $bill->package_paisa - (int) $paid->sum('amount_paisa');
@endphp
@section('head')
    <style>.pos-lines td { border-bottom: 1px dotted #bbb; } .pos-lines .sub { color: #555; font-size: .9em; } .thanks { text-align: center; margin-top: 8px; font-weight: 600; }</style>
@endsection
@section('tools')
    @foreach ($papers as $p)@if ($p !== $paper)<a class="alt" href="{{ route('panel.salon_bills.receipt', array_filter(['salon_bill' => $bill, 'paper' => $p, 'staff' => $withStaff ? 1 : null])) }}">{{ __('outlets.options.receipt_paper.'.$p) }}</a>@endif @endforeach
    <a class="alt" href="{{ route('panel.salon_bills.receipt', array_filter(['salon_bill' => $bill, 'paper' => $paper, 'staff' => $withStaff ? null : 1])) }}">{{ __($withStaff ? 'salon_bills.show.receipt' : 'salon_bills.show.receipt_staff') }}</a>
    <a class="alt" href="{{ route('panel.salon_bills.show', $bill) }}">{{ __('ui.back_to_list') }}</a>
@endsection
@section('stamp')
    @unless ($bill->stands())<div class="stamp">{{ $r('reversed') }}</div>@endunless
@endsection
@section('body')
    <p style="margin:2px 0">{{ $r('customer') }}: {{ $bill->customerLabel($l) }}</p>
    @if ($bill->cardTerm?->card && $bill->card_paisa > 0)<p style="margin:2px 0">{{ $t('receipt.card', ['number' => $n($bill->cardTerm->card->number)]) }}</p>@endif
    <table class="pos-lines">
        <tbody>
            @foreach ($bill->lines as $line)
                <tr><td>{{ $line->name }}@if ((float) $line->qty !== 1.0) × {{ $n(rtrim(rtrim((string) $line->qty, '0'), '.')) }}@endif
                    @if ($withStaff && $line->staff)<div class="sub">{{ $t('receipt.staff', ['name' => $line->staff->name]) }}</div>@endif
                    @if ($line->package)<div class="sub">{{ $t('receipt.package') }}</div>@endif
                    @if ($line->discount_paisa > 0)<div class="sub">{{ $r('discount') }} {{ $money($line->discount_paisa) }}</div>@endif</td>
                    <td class="num">{{ $money($line->net_paisa + $line->vat_paisa) }}</td></tr>
            @endforeach
        </tbody>
    </table>
    <table>
        @if ($bill->discount_paisa > 0)<tr class="totals"><td>{{ $r('discount') }}</td><td class="num">{{ $money($bill->discount_paisa) }}</td></tr>@endif
        @if ($bill->vat_paisa > 0)<tr><td>{{ $r('vat_included') }}</td><td class="num">{{ $money($bill->vat_paisa) }}</td></tr>@endif
        <tr class="big"><td>{{ $r('total') }}</td><td class="num">{{ $money($bill->total_paisa) }}</td></tr>
        @if ($bill->package_paisa > 0)<tr><td>{{ $t('figures.package') }}</td><td class="num">{{ $money($bill->package_paisa) }}</td></tr>@endif
        @foreach ($paid as $line)<tr><td>{{ $r('paid', ['account' => $l === 'en' ? $line->account?->name_en : $line->account?->name_bn]) }}</td><td class="num">{{ $money((int) $line->amount_paisa) }}</td></tr>@endforeach
        @if ($bill->change_paisa > 0)<tr><td>{{ $r('tendered') }}</td><td class="num">{{ $money($bill->tendered_paisa) }}</td></tr><tr class="big"><td>{{ $r('change') }}</td><td class="num">{{ $money($bill->change_paisa) }}</td></tr>@endif
        @if ($due > 0)<tr><td>{{ $r('due') }}</td><td class="num">{{ $money($due) }}</td></tr>@endif
    </table>
    @foreach ($left as $package)@foreach ($package->lines as $line)
        <p style="margin:2px 0">{{ $t('receipt.left', ['service' => $line->service->label($l), 'n' => $n($line->left())]) }}@if ($package->ends_on), {{ $t('receipt.till', ['date' => $n($package->ends_on->format('d-m-Y'))]) }}@endif</p>
    @endforeach @endforeach
    <p class="muted" style="margin-top:6px">{{ $r('cashier') }}: {{ $bill->creator?->name ?? '-' }} · {{ $n($bill->created_at->timezone('Asia/Dhaka')->format('H:i')) }}</p>
    @if ($layout['footer_text'] === '')<p class="thanks">{{ $r('thanks') }}</p>@endif
@endsection
