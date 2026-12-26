{{-- M58.01 The list of cows on A4. Needs $layout, $title, $columns, $rows. Added by hand (batch 35). --}}
@extends('print_templates::layouts.sheet')
@section('tools')<a class="alt" href="{{ route('panel.dairy_cows.index') }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('body')
    @if ($rows === [])<p>{{ __('dairy_cows.none_gone') }}</p>
    @else
        <table class="grid"><thead><tr>@foreach ($columns as $c)<th @class(['num' => ($c['align'] ?? '') === 'right'])>{{ $c['label'] }}</th>@endforeach</tr></thead>
            <tbody>@foreach ($rows as $row)<tr>@foreach ($columns as $c)<td @class(['num' => ($c['align'] ?? '') === 'right'])>{{ \App\Support\Display::digits((string) $row[$c['key']]) }}</td>@endforeach</tr>@endforeach</tbody></table>
    @endif
@endsection
