{{-- M48.01 The list of members or donors on paper; mobiles only when asked for and allowed. Needs $layout, $title, $rows, $columns, $back. Added by hand (batch 29). --}}
@extends('print_templates::layouts.sheet')
@php use App\Support\Display; @endphp
@section('tools')<a class="alt" href="{{ $back }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('body')
    <table class="grid"><thead><tr>@foreach ($columns as $key)<th>{{ __('community_people.columns.'.$key) }}</th>@endforeach</tr></thead>
        <tbody>@forelse ($rows as $row)<tr>@foreach ($columns as $key)<td>{{ $row[$key] }}</td>@endforeach</tr>@empty<tr><td colspan="{{ count($columns) }}">{{ __('community_people.none_former') }}</td></tr>@endforelse</tbody></table>
    <p style="margin-top:8px"><strong>{{ __('community_people.paper.total', ['n' => Display::number(count($rows))]) }}</strong></p>
    <p class="muted">{{ __('community_people.paper.private') }}</p>
@endsection
