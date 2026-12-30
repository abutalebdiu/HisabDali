{{-- M84.02 The estimate on paper: work and parts with their prices, clearly no bill. Needs $layout, $paper, $title, $docNumber, $docDate, $job, $lines, $sums, $set. Added by hand (batch 47). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\PrintTemplates\Support\PrintLayout; use App\Modules\Stock\Support\Num;
    $l = $layout['language']; $t = fn (string $key, array $v = []) => __('garage_jobs.estimate.'.$key, $v, $l); $n = fn ($v) => PrintLayout::num($layout, $v); $cash = fn (int $p) => PrintLayout::money($layout, $p);
    $qty = fn ($line) => $line->qtyText() === '' ? '' : trim($n(rtrim(rtrim((string) $line->qty, '0'), '.')).' '.$line->unit);
@endphp
@section('tools')@foreach (['a5', 'thermal80', 'thermal58'] as $one) @continue($one === $paper)<a class="alt" href="{{ route('panel.garage_jobs.estimate', ['garageJob' => $job, 'paper' => $one]) }}">{{ __('garage_jobs.slip.papers.'.$one) }}</a> @endforeach<a class="alt" href="{{ route('panel.garage_jobs.show', $job) }}">{{ __('garage_jobs.one', ['n' => $job->number()]) }}</a>@endsection
@section('body')
    <p style="font-weight:700;margin:2px 0">{{ __('garage_jobs.one', ['n' => $n($job->serial)], $l) }} · {{ $job->vehicle?->paperLabel($l) }}</p>
    <p>{{ $job->vehicle?->about($l) }} · {{ $job->name() }}</p>
    <table>
        @foreach ($lines as $line)<tr><td>{{ $line->name }}@if ($qty($line) !== '') × {{ $qty($line) }}@endif @if ($line->kind === 'own')<br><small>{{ __('garage_jobs.kinds.own', [], $l) }}</small>@endif</td><td style="text-align:right">{{ $line->kind === 'own' ? '' : (in_array((string) $line->getKey(), $free, true) ? __('garage_jobs.free', [], $l) : ($line->total() === null ? $t('later') : $cash($line->total()))) }}</td></tr>@endforeach
        @if ($sums['added'] > 0)<tr><td>{{ $t('vat') }}</td><td style="text-align:right">{{ $cash($sums['added']) }}</td></tr>@endif
        <tr class="big"><td>{{ $t('total') }}</td><td style="text-align:right">{{ $cash($sums['pays']) }}</td></tr>
        @if ($sums['vat'] > 0 && $sums['added'] === 0)<tr><td colspan="2"><small>{{ $t('vat_in', ['sum' => $cash($sums['vat'])]) }}</small></td></tr>@endif
    </table>
    <p style="margin-top:10px">{{ $t((int) $set['ask_yes'] === 1 ? 'help' : 'help_free') }}</p>
@endsection
