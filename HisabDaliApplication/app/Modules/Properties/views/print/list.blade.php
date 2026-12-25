{{-- M55.01 A list of units or tenants on paper. Needs $layout, $title, $words, $columns, $rows, $back, $private. Added by hand (batch 33). --}}
@extends('print_templates::layouts.sheet')
@section('tools')<a class="alt" href="{{ $back }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('body')
    <table class="grid"><thead><tr>@foreach ($columns as $key)<th>{{ __($words.'.columns.'.$key) }}</th>@endforeach</tr></thead>
        <tbody>@forelse ($rows as $row)<tr>@foreach ($columns as $key)<td>{{ $row[$key] }}</td>@endforeach</tr>@empty<tr><td colspan="{{ count($columns) }}">{{ __('ui.no_match') }}</td></tr>@endforelse</tbody></table>
    @if ($private)<p class="muted">{{ __('rent_houses.private') }}</p>@endif
@endsection
