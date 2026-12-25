{{-- M56.02 The list of the own papers on paper: no numbers. Needs $layout, $title, $rows. Added by hand (batch 34). --}}
@extends('print_templates::layouts.sheet')
@section('tools')<a class="alt" href="{{ route('panel.my_papers.index') }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('body')
    <table class="grid"><thead><tr>@foreach (['no', 'kind', 'whose', 'expires_on', 'state'] as $key)<th>{{ __('my_papers.columns.'.$key) }}</th>@endforeach</tr></thead>
        <tbody>@forelse ($rows as $row)<tr>@foreach (['no', 'kind', 'whose', 'expires_on', 'state'] as $key)<td>{{ $row[$key] }}</td>@endforeach</tr>@empty<tr><td colspan="5">{{ __('my_papers.none') }}</td></tr>@endforelse</tbody></table>
    <p class="muted">{{ __('my_papers.print_note') }}</p>
@endsection
