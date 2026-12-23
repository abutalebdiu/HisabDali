{{--
    M39.03 The bill of a rental on A4 or 80 mm, on the business's own print
    sheet (print_templates::layouts.sheet), in its language. Before the bill
    is made it says that it is only what it comes to so far. Needs $layout,
    $title, $docNumber, $docDate, $rental, $money, $paper, $papers, $note,
    $vat. Added by hand (batch 24).
--}}
@extends('print_templates::layouts.sheet')

@php
    use App\Modules\PrintTemplates\Support\PrintLayout; use App\Modules\Rentals\Models\RentalCharge; use App\Modules\Vehicles\Support\Vehicles; use Carbon\CarbonImmutable;
    $lang = $layout['language'];
    $r = fn (string $key, array $replace = []) => __('rentals.bill.'.$key, $replace, $lang);
    $m = fn (int $paisa) => ($paisa < 0 ? '−' : '').PrintLayout::money($layout, abs($paisa));
    $at = fn ($time) => PrintLayout::num($layout, CarbonImmutable::instance($time)->setTimezone('Asia/Dhaka')->format('d/m/Y H:i'));
    $sides = class_exists(\App\Modules\RentalHandovers\Support\Handovers::class) ? \App\Modules\RentalHandovers\Support\Handovers::of($rental) : [];
    $km = ($sides['out']?->km ?? null) !== null && ($sides['back']?->km ?? null) !== null ? $sides['back']->km - $sides['out']->km : null;
    $units = rtrim(rtrim(number_format($rental->units, 2, '.', ''), '0'), '.');
@endphp

@section('tools')
    @foreach ($papers as $p)
        @if ($p !== $paper)<a class="alt" href="{{ route('panel.rentals.bill.print', [$rental, 'paper' => $p]) }}">{{ __('rentals.papers.'.$p) }}</a>@endif
    @endforeach
    <a class="alt" href="{{ route('panel.rentals.show', $rental) }}">{{ __('rentals.back') }}</a>
@endsection

@section('body')
    <table>
        <tr><td>{{ $r('customer') }}</td><td class="num" style="white-space:normal">{{ $rental->party?->name }}</td></tr>
        <tr><td>{{ $r('vehicle') }}</td><td class="num" style="white-space:normal">{{ $rental->asset ? Vehicles::label($rental->asset) : '' }}</td></tr>
        <tr><td>{{ $r('booking') }}</td><td class="num">{{ PrintLayout::num($layout, $rental->code()) }}</td></tr>
        <tr><td>{{ $r('from') }}</td><td class="num">{{ $at($rental->out_at ?? $rental->from_at) }}</td></tr>
        <tr><td>{{ $r('to') }}</td><td class="num">{{ $at($rental->back_at ?? $rental->to_at) }}</td></tr>
        @if ($km !== null)<tr><td>{{ $r('km') }}</td><td class="num">{{ PrintLayout::num($layout, rtrim(rtrim(number_format((float) $km, 1, '.', ''), '0'), '.')) }}</td></tr>@endif
    </table>
    <table class="grid">
        <tr><th>{{ $r('what') }}</th><th class="num">{{ $r('amount') }}</th></tr>
        <tr><td>{{ $r('rent') }}@if (in_array($rental->unit, ['hour', 'day'], true)) ({{ PrintLayout::num($layout, __('rentals.units_of.'.$rental->unit, ['n' => $units], $lang)) }} × {{ $m($rental->rate_paisa) }})@endif</td><td class="num">{{ $m($rental->rent_paisa) }}</td></tr>
        @foreach ($rental->charges->sortBy(fn (RentalCharge $c) => $c->kind === RentalCharge::DISCOUNT) as $charge)<tr><td>{{ __('rentals.kinds.'.$charge->kind, [], $lang) }}@if ($charge->label): {{ $charge->label }}@endif</td><td class="num">{{ $m($charge->signed()) }}</td></tr>@endforeach
        <tr class="totals big"><td>{{ $r('total') }}</td><td class="num">{{ $m($money['bill']) }}</td></tr>
        <tr><td>{{ $r('paid') }}</td><td class="num">{{ $m($money['paid']) }}</td></tr>
        <tr class="totals big"><td>{{ $r($money['due'] < 0 ? 'to_back' : 'due') }}</td><td class="num">{{ $m(abs($money['due'])) }}</td></tr>
        @if ($money['deposit'] > 0)<tr><td>{{ $r('deposit') }}</td><td class="num">{{ $m($money['deposit']) }}</td></tr>@endif
    </table>
    @if ($vat)<p class="muted">{{ $r('no_vat') }}</p>@endif
    @if ($note)<p style="margin-top:6px">{{ $note }}</p>@endif
@endsection
