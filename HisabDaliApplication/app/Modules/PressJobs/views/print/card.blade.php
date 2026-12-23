{{-- M46.01 The job card for the workshop: what is printed on what, until when. No price, no cost, no mobile. Needs $layout, $title, $docNumber, $docDate, $job. Added by hand (batch 28). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\PrintTemplates\Support\PrintLayout; use App\Modules\PressRates\Support\PressWords;
    $l = $layout['language']; $t = fn (string $key, array $values = []) => __('press_jobs.'.$key, $values, $l); $n = fn ($x) => PrintLayout::num($layout, $x); $result = $job->estimate?->result; $i = $job->estimate_option;
    $rows = array_filter(['party_id' => $job->customer_name, 'kind' => __('press_estimates.kinds.'.$job->kind, [], $l), 'quantity' => $n(number_format($job->quantity)), 'size' => $job->size, 'paper' => $job->paper, 'colours' => $job->colours, 'finishing' => $job->finishing, 'file_place' => $job->file_place]);
    $option = $i === null ? null : ($result['options'][$i] ?? null); $sheets = $option !== null && $option['qty'] === $job->quantity ? $option['sheets'] : [];
@endphp
@section('tools')<a class="alt" href="{{ route('panel.press_jobs.show', $job) }}">{{ $job->number() }}</a>@endsection
@section('body')
    <p style="font-size:1.4em;margin:4px 0"><strong>{{ $n($job->serial) }}. {{ $job->name }}</strong>@if ($job->urgent) <strong style="border:2px solid #111;padding:0 6px">{{ $t('urgent') }}</strong>@endif</p>
    <p style="font-size:1.2em;margin:2px 0 8px"><strong>{{ $t('fields.due_on') }}: {{ PrintLayout::date($layout, $job->due_on) }}@if ($job->due_time), {{ $n($job->due_time) }}@endif</strong></p>
    <table class="grid">@foreach ($rows as $k => $text)<tr><th style="width:30%;text-align:left">{{ $t('fields.'.$k) }}</th><td>{{ $text }}</td></tr>@endforeach
        <tr><th style="text-align:left">{{ $t('proof') }}</th><td>{{ $job->proof_on || $job->proof_by ? $t('proof_line', ['who' => $job->proof_by ?? '-', 'date' => $job->proof_on ? PrintLayout::date($layout, $job->proof_on) : '-']) : $t('card.proof_open') }}</td></tr></table>
    @if ($sheets !== [])
        <p style="margin:10px 0 2px"><strong>{{ $t('card.sheets') }}</strong></p>
        <table class="grid"><tr><th></th>@foreach (['sheets', 'cuts', 'print_sheet', 'ups', 'plates', 'impressions'] as $k)<th>{{ __('press_estimates.figures.'.$k, [], $l) }}</th>@endforeach</tr>
            @foreach ($sheets as $key => $sheet)@php $part = $result['parts'][$key]; @endphp<tr><td>{{ count($sheets) > 1 ? __('press_estimates.parts.'.$key, [], $l) : '' }}</td><td>{{ $n($sheet['full'] ?? '-') }}</td><td>{{ $n($part['cuts']) }}</td><td>{{ $n(PressWords::plain($part['sheet_w'] / 1000)) }} × {{ $n(PressWords::plain($part['sheet_h'] / 1000)) }}</td><td>{{ $n($part['ups']) }}</td><td>{{ $n($part['plates']) }}</td><td>{{ $n($sheet['impressions'] ?? '-') }}</td></tr>@endforeach</table>
    @endif
    @if ($job->notes)<p style="white-space:pre-line;margin-top:10px">{{ $job->notes }}</p>@endif
@endsection
