{{-- M63.02 The warranty card, one or all of a memo, A6 or 80 mm: no name and no mobile of the customer. Needs $layout, $paper, $title, $docNumber, $docDate, $rows, $self. Written by hand (batch 38). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\PrintTemplates\Support\PrintLayout;
    $l = $layout['language']; $t = fn (string $key, array $v = []) => __('warranties.'.$key, $v, $l); $day = fn ($d) => PrintLayout::num($layout, $d->format('d-m-Y'));
@endphp
@if ($paper === 'a6')
    @section('head')<style>{{ '@' }}page { size: A6; margin: 0; } .paper-a5 .page { width: 105mm; min-height: 148mm; padding: 6mm; font-size: 11px; }</style>@endsection
@endif
@section('tools')
    @foreach (['a6', 'thermal80'] as $p)@if ($p !== $paper)<a class="alt" href="{{ route($self['route'], [$self['id'], 'paper' => $p]) }}">{{ __('warranties.card.papers.'.$p) }}</a>@endif @endforeach
@endsection
@section('stamp')@if ($rows->every(fn ($w) => $w->state === 'void'))<div class="stamp">{{ $t('standing.void') }}</div>@endif @endsection
@section('body')
    @foreach ($rows as $w)
        <div style="border-bottom:1px dashed #999;padding:4px 0;break-inside:avoid">
            <p style="margin:2px 0;font-weight:700">{{ $w->item?->name }}@if ($w->serial_unit_id === null && $w->qty > 1) × {{ PrintLayout::num($layout, (string) $w->qty) }}@endif</p>
            @if ($w->unit)<p style="margin:2px 0;word-break:break-all">{{ __('serials.under', [], $l) }}: {{ $w->unit->label() }}</p>@endif
            <p style="margin:2px 0;font-weight:700">{{ $t('until', ['day' => $day($w->ends_on)]) }}</p>
            <p style="margin:2px 0">{{ $t('fields.starts_on') }}: {{ $day($w->starts_on) }} · {{ $t('fields.given_by') }}: {{ $t('by.'.$w->given_by) }}</p>
            @if ($w->replace_until)<p style="margin:2px 0">{{ $t('replace_until', ['day' => $day($w->replace_until)]) }}</p>@endif
            @if ($w->center)<p style="margin:2px 0">{{ $t('fields.service_center_id') }}: {{ implode(', ', array_filter([$w->center->name, $w->center->place, $w->center->phone])) }}</p>@endif
            @if ($w->words)<p style="margin:2px 0;white-space:pre-line">{{ $t('fields.words') }}: {{ $w->words }}</p>@endif
        </div>
    @endforeach
    <p class="muted" style="margin:6px 0">{{ $t('card.keep') }}</p>
@endsection
