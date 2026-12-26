{{-- M59.03 An empty sheet to write on at the scale: last weight, then room for kilos or girth and length. Needs $layout, $title, $animals, $weights. Added by hand (batch 36). --}}
@extends('print_templates::layouts.sheet')
@php use App\Support\Display; use Carbon\CarbonImmutable; @endphp
@section('head')<style>.paper-a4 table.grid td { height: 10mm; }</style>@endsection
@section('tools')<a class="alt" href="{{ route('panel.fat_weights.index') }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('body')
    @if ($animals->isEmpty())<p>{{ __('fat_weights.none') }}</p>
    @else
        <p>{{ __('fat_weights.fields.day') }}: ........................</p>
        <table class="grid"><thead><tr><th>{{ __('fat_weights.animal') }}</th><th>{{ __('fat_cattle.fields.tag') }}</th><th>{{ __('fat_weights.last') }}</th><th>{{ __('fat_weights.fields.kg') }}</th><th>{{ __('fat_weights.fields.girth') }}</th><th>{{ __('fat_weights.fields.length') }}</th></tr></thead>
            <tbody>@foreach ($animals as $u)@php $w = $weights[(string) $u->getKey()]; @endphp<tr><td>{{ $u->asset->name }}</td><td>{{ $u->tag }}</td><td>@if ($w['last'] !== null){{ Display::quantity($w['last']) }} ({{ Display::date(CarbonImmutable::parse($w['last_on'])) }})@endif</td><td></td><td></td><td></td></tr>@endforeach</tbody></table>
        <p class="muted">{{ __('fat_weights.how_to.girth') }} {{ __('fat_weights.how_to.length') }} {{ __('fat_weights.how_to.estimate') }}</p>
    @endif
@endsection
