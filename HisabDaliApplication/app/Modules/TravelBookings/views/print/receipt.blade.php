{{-- M44.03 The receipt of one instalment, on the business's own print sheet. Needs what BookingMoneyController::receipt gives. Added by hand (batch 27). --}}
@extends('print_templates::layouts.sheet')

@php
    use App\Modules\PrintTemplates\Support\PrintLayout;
    $lang = $layout['language'];
    $r = fn (string $key, array $replace = []) => __('travel_bookings.receipt.'.$key, $replace, $lang);
    $m = fn (int $paisa) => PrintLayout::money($layout, $paisa);
@endphp

@section('tools')
    @foreach ($papers as $p) @if ($p !== $paper)<a class="alt" href="{{ route('panel.travel_bookings.receipt', [$booking, $voucher, 'paper' => $p]) }}">{{ __('travel_bookings.papers.'.$p) }}</a>@endif @endforeach
    <a class="alt" href="{{ route('panel.travel_bookings.show', $booking) }}">{{ __('travel_bookings.buttons.to_booking') }}</a>
@endsection

@if ($reversed) @section('stamp')<div class="stamp">{{ $r('reversed') }}</div>@endsection @endif

@section('body')
    @if ($licence)<p class="center muted" style="margin:0">{{ PrintLayout::num($layout, $licence) }}</p>@endif
    <table>
        <tr><td>{{ $r('from') }}</td><td class="num" style="white-space:normal">{{ $booking->party?->name }}</td></tr>
        <tr><td>{{ $r('booking') }}</td><td class="num">{{ PrintLayout::num($layout, $booking->number()) }}</td></tr>
        <tr><td>{{ $r('group') }}</td><td class="num" style="white-space:normal">{{ $booking->group->name }} ({{ PrintLayout::num($layout, $booking->group->departs_on->format('d/m/Y')) }})</td></tr>
        <tr><td>{{ $r('by') }}</td><td class="num" style="white-space:normal">{{ $voucher->lines->first()?->account?->label() }}</td></tr>
        <tr class="totals big"><td>{{ $r('amount') }}</td><td class="num">{{ $m((int) $voucher->total_paisa) }}</td></tr>
        <tr><td>{{ $r('total') }}</td><td class="num">{{ $m($money['total']) }}</td></tr>
        <tr><td>{{ $r('paid') }}</td><td class="num">{{ $m($money['paid']) }}</td></tr>
        <tr><td>{{ $r('left') }}</td><td class="num">{{ $m($money['left']) }}</td></tr>
    </table>
    <p class="muted">{{ $r('as_of', ['date' => PrintLayout::num($layout, now('Asia/Dhaka')->format('d/m/Y'))]) }}</p>
@endsection
