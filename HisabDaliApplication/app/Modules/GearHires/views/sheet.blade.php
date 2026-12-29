{{-- M68.05 The paper to sign when the things go (A4): numbers, days, rent, deposit. No mobile. Needs $layout, $paper, $title, $docNumber, $docDate, $hire, $money. Added by hand (batch 41). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\PrintTemplates\Support\PrintLayout;
    $l = $layout['language']; $t = fn (string $key, array $v = []) => __('gear_hires.'.$key, $v, $l); $cash = fn (int $paisa) => PrintLayout::money($layout, $paisa); $n = fn ($v) => PrintLayout::num($layout, $v); $unit = fn ($line) => __('event_gears.options.unit.'.$line->unit, [], $l);
@endphp
@section('tools')<a class="alt" href="{{ route('panel.gear_hires.show', $hire) }}">{{ __('gear_hires.sheet.back') }}</a>@endsection
@section('stamp')@if ($hire->state === 'cancelled')<div class="stamp">{{ $t('states.cancelled') }}</div>@endif @endsection
@section('body')
    <p style="margin:2px 0">{{ $t('sheet.customer') }}: <strong>{{ $hire->customer() }}</strong></p>
    <p style="margin:2px 0">{{ $t('fields.out_on') }}: <strong>{{ $n(($hire->gone_on ?? $hire->out_on)->format('d-m-Y')) }}</strong> · {{ $t('fields.back_on') }}: <strong>{{ $n($hire->back_on->format('d-m-Y')) }}</strong></p>
    @if ($hire->place)<p style="margin:2px 0">{{ $t('fields.place') }}: {{ $hire->place }}</p>@endif
    <table><thead><tr><th style="text-align:left">{{ $t('sheet.thing') }}</th><th class="num">{{ $t('sheet.number') }}</th><th class="num">{{ $t('sheet.rent') }}</th><th class="num">{{ $t('sheet.came') }}</th></tr></thead><tbody>
        @foreach ($hire->lines as $line) @if ($line->count() > 0)<tr><td>{{ $line->name }}<div class="muted">{{ $t('show.rate_'.$line->rent_by, ['sum' => $cash($line->rate_paisa), 'n' => $n($hire->days)]) }}</div></td><td class="num"><strong>{{ $n($line->count()) }} {{ $unit($line) }}</strong></td><td class="num">{{ $cash($line->paisa) }}</td><td class="num">________</td></tr>@endif @endforeach</tbody></table>
    <table>
        @if ($hire->carry_paisa > 0)<tr><td>{{ $hire->carry_words ?? $t('lines.carry') }}</td><td class="num">{{ $cash($hire->carry_paisa) }}</td></tr>@endif
        @if ($hire->late_paisa > 0)<tr><td>{{ $t('lines.late') }}</td><td class="num">{{ $cash($hire->late_paisa) }}</td></tr>@endif
        @if ($hire->damage_paisa > 0)<tr><td>{{ $t('sheet.damage') }}</td><td class="num">{{ $cash($hire->damage_paisa) }}</td></tr>@endif
        @if ($hire->discount_paisa > 0)<tr><td>{{ $t('show.discount') }}</td><td class="num">- {{ $cash($hire->discount_paisa) }}</td></tr>@endif
        @if ($hire->state !== 'cancelled')
            @if ($money['vat'] > 0)<tr><td>{{ $t('show.vat') }}</td><td class="num">{{ $cash($money['vat']) }}</td></tr>@endif
            <tr class="big"><td>{{ $t('show.total') }}</td><td class="num">{{ $cash($money['total']) }}</td></tr><tr><td>{{ $t('show.paid') }}</td><td class="num">{{ $cash($money['paid']) }}</td></tr><tr class="big"><td>{{ $t('show.due') }}</td><td class="num">{{ $cash($money['due']) }}</td></tr>@endif
        <tr><td>{{ $t('show.deposit') }}</td><td class="num">{{ $cash($money['deposit']) }}</td></tr>
    </table>
    <p style="margin:8px 0">{{ $t('sheet.words') }}</p>
    <table style="margin-top:48px"><tr><td style="border:0">______________<br>{{ $t('sheet.sign') }}</td><td style="border:0;text-align:right">______________<br>{{ $t('sheet.sign_us') }}</td></tr></table>
@endsection
