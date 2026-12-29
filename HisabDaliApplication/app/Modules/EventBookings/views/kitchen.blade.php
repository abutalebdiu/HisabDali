{{-- M68.01 The sheet for the kitchen and the decorator (A4): when, where, how many, what; no sum and no mobile. Needs $layout, $paper, $title, $docNumber, $docDate, $booking. Added by hand (batch 40). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\PrintTemplates\Support\PrintLayout;
    $l = $layout['language']; $t = fn (string $key, array $v = []) => __('event_bookings.'.$key, $v, $l); $n = fn ($v) => PrintLayout::num($layout, $v);
    $hours = implode(' - ', array_filter([$booking->starts_at ? $n(substr($booking->starts_at, 0, 5)) : null, $booking->ends_at ? $n(substr($booking->ends_at, 0, 5)) : null]));
@endphp
@section('tools')<a class="alt" href="{{ route('panel.event_bookings.show', $booking) }}">{{ __('event_bookings.sheet.back') }}</a>@endsection
@section('stamp')@if ($booking->state === 'cancelled')<div class="stamp">{{ $t('states.cancelled') }}</div>@endif @endsection
@section('body')
    <p style="margin:2px 0;font-size:1.2em;font-weight:700">{{ $booking->title }}</p>
    <p style="margin:2px 0;font-size:1.2em">{{ $t('show.day') }}: <strong>{{ $n($booking->event_on->format('d-m-Y')) }}</strong> · {{ $booking->hall_id === null ? $t('outside') : $booking->hall?->name }}@if ($booking->shift), {{ $booking->shift->name }}@endif @if ($hours) · {{ $hours }}@endif</p>
    @if ($booking->place)<p style="margin:2px 0">{{ $t('sheet.place') }}: {{ $booking->place }}</p>@endif
    <p style="margin:2px 0;font-size:1.2em">{{ $t('show.guests') }}: <strong>{{ $n($booking->guests) }}</strong></p>
    <table><tbody>@foreach ($booking->lines as $line)@if ($line->kind !== 'hall')<tr><td><strong>{{ $line->name }}</strong>@if ($line->contents)<ul style="margin:2px 0;padding-left:18px">@foreach ($line->contents as $one)<li>{{ $one }}</li>@endforeach</ul>@endif</td><td class="num">{{ $n($line->qty) }}</td></tr>@endif @endforeach</tbody></table>
    @if ($booking->note)<p style="white-space:pre-line">{{ $t('sheet.note') }}: {{ $booking->note }}</p>@endif
@endsection
