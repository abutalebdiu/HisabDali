{{-- M76.01 The list of a day for the doctor; names only for who may see patients. Needs $layout, $business, $title, $sittings, $names, $back. Added by hand (batch 44). --}}
@extends('print_templates::layouts.sheet')
@php use App\Modules\ChamberSerials\Support\Hours; use App\Support\Display; $w = fn (string $k, array $v = []) => __('chamber_serials.'.$k, $v); @endphp
@section('tools')<a class="alt" href="{{ $back }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('body')
    @forelse ($sittings as $s)
        <p style="margin-top:10px">@if ($s->place){{ \App\Modules\ChamberPlaces\Support\Places::name($business, $s->place) }} · @endif<strong>{{ $s->until !== null ? Hours::span($s->from, $s->until) : ($s->from === '' ? $w('no_time') : $w('old_time', ['time' => Hours::clock($s->from)])) }}</strong> · {{ $w('taken_n', ['n' => Display::number($s->taken)]) }}</p>
        <table class="grid"><thead><tr><th>{{ $w('fields.number') }}</th>@if ($names)<th>{{ __('chamber_patients.fields.name') }}</th>@endif<th>{{ $w('fields.kind') }}</th><th>{{ $w('fields.state') }}</th></tr></thead>
            <tbody>@forelse ($s->serials->where('state', '!=', 'cancelled') as $x)<tr><td>{{ Display::number($x->number) }}</td>@if ($names)<td>{{ $x->patient?->name() }}</td>@endif<td>{{ $w('kinds.'.$x->kind) }}</td><td>{{ $w('states.'.$x->state) }}</td></tr>@empty<tr><td colspan="4">{{ $w('none') }}</td></tr>@endforelse</tbody></table>
    @empty<p>{{ $w('none') }}</p>@endforelse
    @if ($names)<p class="muted">{{ $w('private') }}</p>@endif
@endsection
