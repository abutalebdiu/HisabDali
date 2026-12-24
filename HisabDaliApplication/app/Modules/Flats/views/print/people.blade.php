{{-- M50.01 Owners and tenants on paper; mobiles only when asked for and allowed. Needs $layout, $title, $rows, $columns, $back. Added by hand (batch 31). --}}
@extends('print_templates::layouts.sheet')
@section('tools')<a class="alt" href="{{ $back }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('body')
    <table class="grid"><thead><tr>@foreach ($columns as $key)<th>{{ __('flats.people.columns.'.$key) }}</th>@endforeach</tr></thead>
        <tbody>@forelse ($rows as $row)<tr>@foreach ($columns as $key)<td>{{ $row[$key] }}</td>@endforeach</tr>@empty<tr><td colspan="{{ count($columns) }}">{{ __('flats.people.none') }}</td></tr>@endforelse</tbody></table>
    <p class="muted">{{ __('flats.people.private') }}</p>
@endsection
