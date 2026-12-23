{{-- M44.04 The receipt for the customer: the agency with its registration, the journey, each ticket and the real price; never what the airline took. Needs $layout, $title, $docNumber, $docDate, $sale, $money, $licence. Added by hand (batch 27). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\PrintTemplates\Support\PrintLayout;
    $l = $layout['language']; $t = fn (string $key, array $values = []) => __('air_tickets.'.$key, $values, $l); $n = fn ($v) => PrintLayout::num($layout, $v); $day = fn ($d) => $n($d->format('d-m-Y'));
@endphp
@section('body')
    @if ($licence)<p style="margin:2px 0">{{ $licence }}</p>@endif
    <p style="margin:2px 0">{{ $t('receipt.customer') }}: {{ $sale->party?->name ?? $sale->tickets->first()->name }}</p>
    <p style="margin:2px 0">{{ $t('receipt.airline') }}: {{ $sale->airline->name }}</p>
    <p style="margin:2px 0">{{ $t('receipt.way') }}: {{ $sale->way() }}@if ($sale->pnr) · PNR: {{ $sale->pnr }}@endif</p>
    <table>
        @foreach ($sale->tickets->reject->isVoid() as $ticket)
            <tr><td>{{ $ticket->name }}@if ($ticket->ticket_number)<br><small>{{ $t('receipt.number') }}: {{ $ticket->ticket_number }}</small>@endif<br><small>{{ $ticket->departs_on ? $t('leaves', ['date' => $day($ticket->departs_on)]) : $t('no_day') }}@if ($ticket->returns_on), {{ $t('comes_back', ['date' => $day($ticket->returns_on)]) }}@endif</small></td>
                <td class="num">{{ PrintLayout::money($layout, \App\Modules\AirTickets\Support\TicketChanges::sums($ticket)['price']) }}</td></tr>
        @endforeach
        <tr class="big"><td>{{ $t('receipt.price') }}</td><td class="num">{{ PrintLayout::money($layout, $money['price']) }}</td></tr>
        @if ($money['back'] > 0)<tr><td>{{ $t('receipt.back') }}</td><td class="num">{{ PrintLayout::money($layout, $money['back']) }}</td></tr>@endif
        <tr><td>{{ $money['due'] > 0 ? $t('receipt.due') : $t('receipt.no_due') }}</td><td class="num">{{ $money['due'] > 0 ? PrintLayout::money($layout, $money['due']) : '' }}</td></tr>
    </table>
@endsection
