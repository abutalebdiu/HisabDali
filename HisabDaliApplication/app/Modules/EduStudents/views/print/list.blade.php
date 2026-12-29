{{-- M73.01, M74.02 A class or everybody on paper; mobiles only when asked for. Needs $layout, $title, $rows, $columns, $back. Added by hand (batch 43). --}}
@extends('print_templates::layouts.sheet')
@section('tools')<a class="alt" href="{{ $back }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('body')
    <table class="grid"><thead><tr>@foreach ($columns as $key)<th>{{ $w('edu_students.columns.'.$key) }}</th>@endforeach</tr></thead>
        <tbody>@forelse ($rows as $row)<tr>@foreach ($columns as $key)<td>{{ $row[$key] }}</td>@endforeach</tr>@empty<tr><td colspan="{{ count($columns) }}">{{ __('edu_students.none.here') }}</td></tr>@endforelse</tbody></table>
    <p style="margin-top:8px"><strong>{{ __('edu_students.count', ['n' => \App\Modules\EduStudents\Support\EduSettings::num(count($rows))]) }}</strong></p>
    <p class="muted">{{ __('edu_students.private') }}</p>
@endsection
