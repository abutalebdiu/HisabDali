{{-- M12.08 Preview of one print template: a sample document on the real print sheet. Written by hand. --}}
@extends('print_templates::layouts.sheet')

@php
    use App\Modules\PrintTemplates\Support\PrintLayout;
    $l = $layout['language'];
    $s = fn (string $key) => __('print_templates.sample.'.$key, [], $l);
@endphp

@section('tools')
    @foreach (\App\Modules\PrintTemplates\Support\PrintTemplateSettings::PAPERS as $p)
        @if ($p !== $layout['paper'])
            <a class="alt" href="{{ route('panel.print_templates.preview', [$printTemplate, 'paper' => $p]) }}">{{ __('print_templates.options.paper.'.$p) }}</a>
        @endif
    @endforeach
    <a class="alt" href="{{ route('panel.print_templates.show', $printTemplate) }}">{{ __('ui.back_to_list') }}</a>
@endsection

@section('body')
    <p>{{ $s('party') }}</p>
    <table class="grid">
        <thead>
            <tr><th>{{ $s('item') }}</th><th class="num">{{ $s('qty') }}</th><th class="num">{{ $s('rate') }}</th><th class="num">{{ $s('amount') }}</th></tr>
        </thead>
        <tbody>
            <tr><td>{{ $s('line1') }}</td><td class="num">{{ PrintLayout::num($layout, '2') }}</td><td class="num">{{ PrintLayout::money($layout, 50000) }}</td><td class="num">{{ PrintLayout::money($layout, 100000) }}</td></tr>
            <tr><td>{{ $s('line2') }}</td><td class="num">{{ PrintLayout::num($layout, '1') }}</td><td class="num">{{ PrintLayout::money($layout, 25050) }}</td><td class="num">{{ PrintLayout::money($layout, 25050) }}</td></tr>
        </tbody>
    </table>
    <table>
        <tr class="big totals"><td>{{ $s('total') }}</td><td class="num">{{ PrintLayout::money($layout, 125050) }}</td></tr>
    </table>
@endsection
