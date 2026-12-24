{{-- M48.07 The things on paper with boxes to tick. Needs $layout, $title, $things, $rows. Added by hand (batch 30). --}}
@extends('print_templates::layouts.sheet')
@php use App\Support\Display; $lang = $layout['language']; $w = fn (string $key) => __('mosque_assets.'.$key, [], $lang); @endphp
@section('tools')<a class="alt" href="{{ route('panel.mosque_assets.index', ['group' => 'things']) }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('body')
    <table class="grid"><thead><tr>@foreach (['tick', 'name', 'kept_at', 'pieces', 'counted', 'condition', 'words'] as $c)<th>{{ $w('columns.'.$c) }}</th>@endforeach</tr></thead>
        <tbody>@forelse ($things as $a) @php $row = $rows[(string) $a->getKey()] ?? null; @endphp<tr><td style="width:10mm;height:10mm"></td><td>{{ $a->name }}</td><td>{{ $row?->kept_at }}</td><td class="num">{{ $row?->pieces !== null ? Display::number((string) $row->pieces) : '' }}</td><td style="min-width:18mm"></td><td>{{ $row?->condition ? $w('conditions.'.$row->condition) : '' }}</td><td style="min-width:35mm"></td></tr>
        @empty<tr><td colspan="7">{{ $w('none.things') }}</td></tr>@endforelse</tbody></table>
    <div class="signatures"><div>{{ $w('paper.who') }}</div><div>{{ $w('paper.day') }}</div></div>
@endsection
