{{-- M48.07 Land, buildings and things of the mosque on paper. Needs $layout, $title, $places, $things, $rows, $business. Added by hand (batch 30). --}}
@extends('print_templates::layouts.sheet')
@php use App\Modules\MosqueAssets\Support\AssetsBook; use App\Support\Display; $lang = $layout['language']; $w = fn (string $key) => __('mosque_assets.'.$key, [], $lang); @endphp
@section('tools')<a class="alt" href="{{ route('panel.mosque_assets.index') }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('body')
    <h3>{{ $w('nav.places') }}</h3>
    <table class="grid"><thead><tr>@foreach (['name', 'came', 'mouza', 'dag', 'khatian', 'area', 'deed', 'use'] as $c)<th>{{ $w('columns.'.$c) }}</th>@endforeach</tr></thead>
        <tbody>@forelse ($places as $a) @php $row = $rows[(string) $a->getKey()] ?? null; @endphp<tr><td><strong>{{ $a->name }}</strong><br><small>{{ $a->typeLabel() }}</small></td><td>{{ $row?->came ? $w('came.'.$row->came) : '' }}@if ($row?->came_by)<br><small>{{ $row->came_by }}</small>@endif</td><td>{{ $row?->mouza }}</td><td>{{ Display::digits((string) $row?->dag) }}</td><td>{{ Display::digits((string) $row?->khatian) }}</td><td>{{ AssetsBook::area($a, $business) }}</td><td>{{ Display::digits((string) $row?->deed_no) }}@if ($row?->deed_on)<br><small>{{ Display::date($row->deed_on) }}</small>@endif @if ($row?->waqf_no)<br><small>{{ $w('fields.waqf_no') }}: {{ Display::digits($row->waqf_no) }}</small>@endif</td><td>{{ $row?->used_for ? $w('uses.'.$row->used_for) : '' }}@if ($row?->used_by)<br><small>{{ $row->used_by }}</small>@endif</td></tr>
        @empty<tr><td colspan="8">{{ $w('none.places') }}</td></tr>@endforelse</tbody></table>
    <h3>{{ $w('nav.things') }}</h3>
    <table class="grid"><thead><tr>@foreach (['name', 'pieces', 'kept_at', 'condition', 'came', 'looked_on'] as $c)<th>{{ $w('columns.'.$c) }}</th>@endforeach</tr></thead>
        <tbody>@forelse ($things as $a) @php $row = $rows[(string) $a->getKey()] ?? null; @endphp<tr><td>{{ $a->name }}</td><td class="num">{{ $row?->pieces !== null ? Display::number((string) $row->pieces) : '' }}</td><td>{{ $row?->kept_at }}</td><td>{{ $row?->condition ? $w('conditions.'.$row->condition) : '' }}</td><td>{{ implode(', ', array_filter([$row?->came ? $w('came.'.$row->came) : null, $row?->came_by])) }}</td><td>{{ $row?->looked_on ? Display::date($row->looked_on) : '' }}</td></tr>
        @empty<tr><td colspan="6">{{ $w('none.things') }}</td></tr>@endforelse</tbody></table>
    <p class="muted">{{ $w('paper.private') }}</p>
@endsection
