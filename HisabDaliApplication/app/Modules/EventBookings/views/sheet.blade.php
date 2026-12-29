{{-- M68.01 The booking sheet for the customer (A4): what was agreed, sums, and the rules as they stood that day. No mobile. Needs $layout, $paper, $title, $docNumber, $docDate, $booking, $money, $rules. Added by hand (batch 40). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\PrintTemplates\Support\PrintLayout;
    $l = $layout['language']; $t = fn (string $key, array $v = []) => __('event_bookings.'.$key, $v, $l); $cash = fn (int $paisa) => PrintLayout::money($layout, $paisa); $n = fn ($v) => PrintLayout::num($layout, $v);
@endphp
@section('tools')<a class="alt" href="{{ route('panel.event_bookings.show', $booking) }}">{{ __('event_bookings.sheet.back') }}</a>@endsection
@section('stamp')@if ($booking->state === 'cancelled')<div class="stamp">{{ $t('states.cancelled') }}</div>@endif @endsection
@section('body')
    <p style="margin:2px 0">{{ $t('sheet.customer') }}: {{ $booking->customer() }}</p>
    <p style="margin:2px 0;font-weight:700">{{ $booking->title }}</p>
    <p style="margin:2px 0">{{ $t('show.day') }}: <strong>{{ $n($booking->event_on->format('d-m-Y')) }}</strong> · {{ $booking->hall_id === null ? $t('outside') : $booking->hall?->name }}@if ($booking->shift), {{ $booking->shift->name }}@endif</p>
    @if ($booking->place)<p style="margin:2px 0">{{ $t('sheet.place') }}: {{ $booking->place }}</p>@endif
    <p style="margin:2px 0">{{ $t('show.guests') }}: {{ $n($booking->guests) }}@if ($booking->charged_guests !== null) · {{ $t('show.charged', ['n' => $n($booking->charged_guests)]) }}@endif</p>
    <table><tbody>@foreach ($booking->lines as $line)<tr><td>{{ $line->name }}@if ($line->unit === 'per_guest' || $line->qty > 1) · {{ $n($line->qty) }} × {{ $cash($line->rate_paisa) }}@endif @if ($line->contents)<div class="muted">{{ implode(', ', $line->contents) }}</div>@endif</td><td class="num">{{ $cash($line->paisa) }}</td></tr>@endforeach</tbody></table>
    <table>
        @if ($booking->discount_paisa > 0)<tr><td>{{ $t('show.discount') }}</td><td class="num">- {{ $cash($booking->discount_paisa) }}</td></tr>@endif
        @if ($money['vat'] > 0)<tr><td>{{ $t('sheet.vat') }}</td><td class="num">{{ $cash($money['vat']) }}</td></tr>@endif
        <tr class="big"><td>{{ $t('sheet.total') }}</td><td class="num">{{ $cash($booking->state === 'cancelled' ? $booking->total_paisa : $money['total']) }}</td></tr>
        <tr><td>{{ $t('sheet.paid') }}</td><td class="num">{{ $cash($booking->state === 'cancelled' ? $money['taken'] : $money['paid']) }}</td></tr>
        @if ($booking->state !== 'cancelled')<tr class="big"><td>{{ $t('sheet.left') }}</td><td class="num">{{ $cash($money['due']) }}</td></tr>@endif
    </table>
    @if ($rules !== [])<p style="margin:8px 0 2px;font-weight:700">{{ $t('sheet.rules') }}</p><ul style="margin:0;padding-left:18px">@foreach ($rules as $rule)<li>{{ $rule }}</li>@endforeach</ul>@endif
    <table style="margin-top:48px"><tr><td style="border:0">______________<br>{{ $t('sheet.sign') }}</td><td style="border:0;text-align:right">______________<br>{{ $t('sheet.sign_us') }}</td></tr></table>
@endsection
