{{--
    M39.02 Both lists on one sheet (A4) to sign by hand: what is written is
    printed, the rest is left open to fill in with a pen, so it can also be
    printed before the vehicle goes out. On the business's own print sheet,
    in the language of its papers. Needs $layout, $title, $docNumber,
    $docDate, $rental, $sides, $tank, $things. Added by hand (batch 24).
--}}
@extends('print_templates::layouts.sheet')

@php
    use App\Modules\PrintTemplates\Support\PrintLayout; use App\Modules\RentalHandovers\Support\HandoverWords;
    $lang = $layout['language'];
    $w = fn (string $key, array $replace = []) => __('rental_handovers.'.$key, $replace, $lang);
    $time = fn ($at) => $at === null ? '' : PrintLayout::num($layout, $at->setTimezone('Asia/Dhaka')->format('d/m/Y H:i'));
    $km = fn ($n) => PrintLayout::num($layout, rtrim(rtrim(number_format((float) $n, 1, '.', ''), '0'), '.'));
    ['out' => $o, 'back' => $b] = $sides;
    $open = '....................';
    $was = ['out' => collect((array) $o?->things)->keyBy('key'), 'back' => collect((array) $b?->things)->keyBy('key')];
    // The kind and the number of the vehicle; its label is in the language of the page.
    $reg = \App\Modules\Vehicles\Support\Vehicles::regOf($rental->asset);
    $vehicle = trim(\App\Modules\Vehicles\Support\Vehicles::kindLabel(\App\Modules\Vehicles\Support\Vehicles::kindOf($rental->asset), $lang).' '.($reg === null ? $rental->asset->name : PrintLayout::code($layout, $reg)));
@endphp

@section('tools')
    <a class="alt" href="{{ route('panel.rentals.show', $rental) }}">{{ __('rental_handovers.paper.booking') }}</a>
@endsection

@section('head')
    <style>.paper-a4 .page { font-size: 12.5px; } .pen td { height: 24px; } .sign { display: grid; grid-template-columns: 1fr 1fr 1fr 1fr; gap: 14px; margin-top: 44px; } .sign div { border-top: 1px solid #111; padding-top: 3px; text-align: center; font-size: .9em; }</style>
@endsection

@section('body')
    <table>
        <tr><td>{{ $w('paper.vehicle') }}</td><td><strong>{{ $vehicle }}</strong></td><td>{{ $w('paper.customer') }}</td><td><strong>{{ $rental->party->name }}</strong></td></tr>
        <tr><td>{{ $w('paper.from') }}</td><td>{{ $time($rental->from_at) }}</td><td>{{ $w('paper.to') }}</td><td>{{ $time($rental->to_at) }}</td></tr>
        <tr><td>{{ $w('paper.fuel_by') }}</td><td>{{ $w('paper.fuel_'.$rental->fuel_by) }}</td><td>{{ $w('paper.km_included') }}</td><td>{{ $rental->km_included === null ? $w('paper.no_limit') : $km($rental->km_included).' '.$w('km') }}</td></tr>
    </table>
    <table class="grid pen">
        <tr><th></th><th style="width:36%">{{ $w('out.column') }}</th><th style="width:36%">{{ $w('back.column') }}</th></tr>
        <tr><td>{{ $w('fields.at') }}</td><td>{{ $o ? $time($o->at) : '' }}</td><td>{{ $b ? $time($b->at) : '' }}</td></tr>
        <tr><td>{{ $w('fields.km') }}</td>@foreach ([$o, $b] as $side)<td>{{ $side === null ? '' : ($side->km === null ? $w('no_meter') : $km($side->km)) }}</td>@endforeach</tr>
        @if ($tank)<tr><td>{{ $w('tank.'.$tank) }}</td>@foreach ([$o, $b] as $side)<td>{{ $side === null ? $w('paper.eighths') : HandoverWords::level($side->fuel, $lang) }}</td>@endforeach</tr>@endif
        @foreach ($things as $thing)
            <tr><td>{{ HandoverWords::thing($thing, $lang) }}</td>@foreach (['out', 'back'] as $name) @php $is = $was[$name][$thing['key']] ?? null; @endphp<td>@if ($is){{ $w('states.'.$is['state']) }}@if ($is['note'] ?? null) ({{ $is['note'] }})@endif @elseif ($sides[$name] === null)<span class="muted">☐ {{ $w('states.ok') }} &nbsp; ☐ {{ $w('states.missing') }} &nbsp; ☐ {{ $w('states.damaged') }}</span>@endif</td>@endforeach</tr>
        @endforeach
        <tr><td>{{ $w('fields.marks') }}</td><td>{{ $o?->marks }}</td><td>{{ $b?->marks }}</td></tr>
        <tr><td>{{ $w('fields.note') }}</td><td>{{ $o?->note }}</td><td>{{ $b?->note }}</td></tr>
        <tr><td>{{ $w('fields.giver') }}</td><td>{{ $o?->giver }}</td><td>{{ $b?->giver }}</td></tr>
        <tr><td>{{ $w('fields.taker') }}</td><td>{{ $o?->taker }}</td><td>{{ $b?->taker }}</td></tr>
    </table>
    <p style="margin-top:12px">{{ $w('paper.text') }}</p>
    <div class="sign">@foreach (['out_giver', 'out_taker', 'back_giver', 'back_taker'] as $sign)<div>{{ $w('paper.sign_'.$sign) }}</div>@endforeach</div>
    <p class="muted" style="margin-top:14px">{{ $w('paper.by_hand') }}</p>
@endsection
