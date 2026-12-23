{{--
    M44.03 The booking form on paper, on the business's own print sheet, in
    its language: who books, who travels, prices, instalments and what was
    paid, the terms the agency wrote itself, and places to sign by hand.
    Never a passport number. Needs what BookingController::paper gives. Added
    by hand (batch 27).
--}}
@extends('print_templates::layouts.sheet')

@php
    use App\Modules\PrintTemplates\Support\PrintLayout; use Carbon\CarbonImmutable;
    $lang = $layout['language'];
    $r = fn (string $key, array $replace = []) => __('travel_bookings.paper.'.$key, $replace, $lang);
    $m = fn (int $paisa) => PrintLayout::money($layout, $paisa);
    $d = fn ($day) => PrintLayout::num($layout, CarbonImmutable::parse($day)->format('d/m/Y'));
    $cancelled = $booking->state === 'cancelled';
@endphp

@section('tools')
    @foreach ($papers as $p) @if ($p !== $paper)<a class="alt" href="{{ route('panel.travel_bookings.form', [$booking, 'paper' => $p]) }}">{{ __('travel_bookings.papers.'.$p) }}</a>@endif @endforeach
    <a class="alt" href="{{ route('panel.travel_bookings.show', $booking) }}">{{ __('travel_bookings.buttons.to_booking') }}</a>
@endsection

@if ($cancelled) @section('stamp')<div class="stamp">{{ __('travel_bookings.states.cancelled', [], $lang) }}</div>@endsection @endif

@section('body')
    @foreach ($licences as $licence)<p class="center muted" style="margin:0">{{ PrintLayout::num($layout, $licence) }}</p>@endforeach
    <table>
        <tr><td>{{ $r('customer') }}</td><td style="font-weight:600">{{ $booking->party?->name }}</td></tr>
        @if ($booking->party?->mobile)<tr><td>{{ $r('mobile') }}</td><td>{{ PrintLayout::num($layout, \App\Modules\AccountSecurity\Support\Mobile::local($booking->party->mobile)) }}</td></tr>@endif
        <tr><td>{{ $r('package') }}</td><td>{{ $booking->group->package?->name }}@if ($booking->group->package?->name !== $booking->group->name) · {{ $booking->group->name }}@endif</td></tr>
        <tr><td>{{ $r('days') }}</td><td>{{ $d($booking->group->departs_on) }} {{ $r('until') }} {{ $d($booking->group->returns_on) }}</td></tr>
        @if ($booking->state === 'waiting')<tr><td>{{ $r('state') }}</td><td>{{ $r('waiting') }}</td></tr>@endif
    </table>
    <table class="grid">
        <tr><th>{{ $r('no') }}</th><th>{{ $r('who') }}</th><th>{{ $r('price_for') }}</th><th class="num">{{ $r('price') }}</th></tr>
        @foreach ($booking->lines as $i => $one)<tr><td>{{ PrintLayout::num($layout, $i + 1) }}</td><td>{{ $names && $one->who() ? ($lang === 'en' && $one->traveller ? $one->traveller->name : $one->who()) : '' }}</td><td>{{ $one->priceLabel($lang) }}</td><td class="num">{{ $m($one->price_paisa) }}</td></tr>@endforeach
        @if ($booking->discount_paisa > 0)<tr><td colspan="3">{{ $r('discount') }}</td><td class="num">− {{ $m($booking->discount_paisa) }}</td></tr>@endif
        <tr class="totals big"><td colspan="3">{{ $r('total') }}</td><td class="num">{{ $m($booking->total_paisa) }}</td></tr>
        <tr><td colspan="3">{{ $r('paid') }}</td><td class="num">{{ $m($money['paid']) }}</td></tr>
        @if (! $cancelled)<tr class="totals big"><td colspan="3">{{ $r('left') }}</td><td class="num">{{ $m($money['left']) }}</td></tr>@endif
    </table>
    @if ($money['rows'] !== [])
        <p style="margin:10px 0 0;font-weight:600">{{ $r('dues') }}</p>
        <table class="grid"><tr><th>{{ $r('no') }}</th><th>{{ $r('day') }}</th><th class="num">{{ $r('amount') }}</th><th class="num">{{ $r('paid') }}</th></tr>
            @foreach ($money['rows'] as $row)<tr><td>{{ PrintLayout::num($layout, $row['no']) }}</td><td>{{ $d($row['due_on']) }}</td><td class="num">{{ $m($row['paisa']) }}</td><td class="num">{{ $row['paid'] > 0 ? $m($row['paid']) : '' }}</td></tr>@endforeach</table>
    @endif
    @if ($paidRows->isNotEmpty())
        <p style="margin:10px 0 0;font-weight:600">{{ $r('receipts') }}</p>
        <table class="grid"><tr><th>{{ $r('receipt_no') }}</th><th>{{ $r('day') }}</th><th class="num">{{ $r('amount') }}</th></tr>@foreach ($paidRows as $row)<tr><td>{{ PrintLayout::num($layout, (string) $row->number) }}</td><td>{{ $d($row->voucher_date) }}</td><td class="num">{{ $m((int) $row->total_paisa) }}</td></tr>@endforeach</table>
    @endif
    @if (filled($booking->group->package?->terms))<p style="margin:10px 0 0;font-weight:600">{{ $r('terms') }}</p><p style="margin:2px 0;white-space:pre-line">{{ $booking->group->package->terms }}</p>@endif
    @if ($vat)<p class="muted">{{ $r('no_vat') }}</p>@endif
    <div class="signatures"><div>{{ $r('sign_customer') }}</div><div>{{ $r('sign_agency') }}</div></div>
@endsection
