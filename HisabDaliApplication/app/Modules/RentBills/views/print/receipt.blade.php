{{-- M55.03 The receipt of a tenant, with a line to sign. Needs what TakeController::paper gives. Added by hand (batch 34). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\PrintTemplates\Support\PrintLayout; use App\Modules\StaffLeaving\Support\MoneyWords;
    $lang = $layout['language']; $r = fn (string $k, array $v = []) => __('rent_bills.receipt.'.$k, $v, $lang); $place = $voucher->lines->first()?->account; $sum = (int) $voucher->total_paisa;
    $for = collect((array) (((array) $voucher->meta)['for'] ?? []))->map(fn ($m) => in_array($m, ['before', 'ahead'], true) ? __('rent_bills.for.'.$m, [], $lang) : __('mess.months.'.(int) substr($m, 5, 2), [], $lang).' '.PrintLayout::num($layout, substr($m, 0, 4)))->implode(', ');
@endphp
@section('tools')@foreach (['thermal80', 'a5'] as $size)@if ($size !== $paper)<a class="alt" href="{{ route('panel.rent_bills.receipt.print', [$voucher, 'paper' => $size]) }}">{{ __('rent_bills.papers.'.$size) }}</a>@endif @endforeach <a class="alt" href="{{ route('panel.rent_bills.receipt', $voucher) }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('stamp')@if (! $voucher->isPosted())<div class="stamp">{{ $r('gone') }}</div>@endif @endsection
@section('body')
    <table>
        <tr><td>{{ $r('from') }}</td><td class="num" style="white-space:normal"><strong>{{ $voucher->party?->name }}</strong></td></tr>
        <tr><td>{{ $r('unit') }}</td><td class="num" style="white-space:normal">{{ PrintLayout::code($layout, $tenancy->unit->house?->name).', '.\App\Modules\Properties\Models\RentUnit::written((string) $tenancy->unit->number, fn (string $n) => PrintLayout::num($layout, $n)) }}</td></tr>
        @if ($for !== '')<tr><td>{{ $r('for') }}</td><td class="num" style="white-space:normal">{{ $for }}</td></tr>@endif
        <tr class="totals big"><td>{{ $r('sum') }}</td><td class="num">{{ PrintLayout::money($layout, $sum) }}</td></tr>
        <tr><td>{{ $r('where') }}</td><td class="num" style="white-space:normal">{{ $lang === 'en' ? $place?->name_en : $place?->name_bn }}</td></tr>
    </table>
    <p class="muted" style="margin-top:6px">{{ MoneyWords::of($sum, $lang) }}</p>
    @if ($after !== null)<p>{{ $r($after > 0 ? 'owed' : ($after < 0 ? 'ahead' : 'clear'), ['sum' => PrintLayout::money($layout, abs($after))]) }}</p>@endif
    <div class="signatures"><div></div><div>{{ $r('sign') }}</div></div>
@endsection
