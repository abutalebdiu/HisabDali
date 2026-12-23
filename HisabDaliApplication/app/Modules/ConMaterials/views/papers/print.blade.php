{{-- M45.04 The slip that goes with the goods, without any price. Needs $layout, $title, $docNumber, $docDate, $paper. Added by hand (batch 28). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\PrintTemplates\Support\PrintLayout; $l = $layout['language']; $t = fn (string $key) => __('con_materials.print.'.$key, [], $l); $n = fn ($v) => PrintLayout::num($layout, $v); $trim = fn ($v) => str_contains((string) $v, '.') ? rtrim(rtrim((string) $v, '0'), '.') : (string) $v;
    $site = fn ($store, $project) => $store->isSite() && $project ? implode(', ', array_filter([$project->name, $project->site_address])) : $store->name;
    $far = $paper->kind === 'move' ? $paper->toProject : $paper->project;
@endphp
@section('tools')<a class="alt" href="{{ route('panel.con_materials.papers.show', $paper) }}">{{ __('con_materials.print.page') }}</a>@endsection
@section('stamp')@if (! $paper->isDone())<div class="stamp">{{ $t('undone') }}</div>@endif @endsection
@section('body')
    <p style="margin:2px 0">{{ $t('from') }}: {{ $site($paper->fromStore, $paper->project) }}</p>
    <p style="margin:2px 0;font-weight:700">{{ $t('to') }}: {{ $site($paper->toStore, $far) }}</p>
    @foreach (['carried_by', 'vehicle', 'note'] as $field)@if (filled($paper->$field))<p style="margin:2px 0">{{ $t($field) }}: {{ $paper->$field }}</p>@endif @endforeach
    <table class="grid"><thead><tr><th style="width:3em">{{ $t('no') }}</th><th>{{ $t('item') }}</th><th class="num">{{ $t('qty') }}</th></tr></thead>
        <tbody>@foreach ($paper->lines as $line)<tr><td>{{ $n($loop->iteration) }}</td><td>{{ $line->item->name }}</td><td class="num">{{ $n($trim($line->qty)) }} {{ $l === 'en' ? $line->unit->symbol_en : $line->unit->symbol_bn }}</td></tr>@endforeach</tbody></table>
@endsection
