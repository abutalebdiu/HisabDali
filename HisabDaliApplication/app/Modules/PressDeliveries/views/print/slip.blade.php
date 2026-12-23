{{-- M46.03 The slip (চালান) of a delivery. No price and no mobile of the customer. Needs $layout, $title, $docNumber, $docDate, $delivery (with job), $before (pieces that went out before it). Added by hand (batch 29). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\PrintTemplates\Support\PrintLayout;
    $l = $layout['language']; $job = $delivery->job; $t = fn (string $key, array $values = []) => __('press_deliveries.'.$key, $values, $l); $n = fn ($x) => PrintLayout::num($layout, $x); $c = fn (int $x) => $n(number_format($x));
    $rows = array_filter([$t('slip.customer') => $job->customer_name, $t('slip.job') => $job->serial === null ? null : $n($job->serial).'. '.$job->name, __('press_jobs.fields.size', [], $l) => $job->size, __('press_jobs.fields.paper', [], $l) => $job->paper,
        $t('fields.way') => $t('ways.'.$delivery->way), $t('fields.courier_no') => $delivery->courier_no, $t('fields.place') => $delivery->place, $t('fields.taken_by') => $delivery->taken_by, $t('fields.note') => $delivery->note]);
@endphp
@section('tools')<a class="alt" href="{{ route('panel.press_jobs.show', $job) }}">{{ $job->number() }}</a>@endsection
@if ($delivery->cancelled_at)@section('stamp')<div class="stamp">{{ $t('slip.cancelled') }}</div>@endsection @endif
@section('body')
    <table class="grid">@foreach ($rows as $k => $text)<tr><th style="width:34%;text-align:left">{{ $k }}</th><td>{{ $text }}</td></tr>@endforeach</table>
    <table class="grid" style="font-size:1.1em"><tr><th>{{ $t('slip.ordered') }}</th><th>{{ $t('slip.before') }}</th><th>{{ $t('slip.now') }}</th>@if ($delivery->packets)<th>{{ $t('fields.packets') }}</th>@endif<th>{{ $t('slip.left') }}</th></tr>
        <tr><td>{{ $c($job->quantity) }}</td><td>{{ $c($before) }}</td><td><strong>{{ $c($delivery->pieces) }}</strong></td>@if ($delivery->packets)<td>{{ $c($delivery->packets) }}</td>@endif<td>{{ $c(max(0, $job->quantity - $before - $delivery->pieces)) }}</td></tr></table>
@endsection
