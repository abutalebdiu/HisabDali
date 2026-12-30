{{-- M84.02 The slip for who leaves a vehicle here: number, vehicle, meter, problems, what was left inside, day; a sum only when there is an estimate; no mobile. Needs $layout, $paper, $title, $docNumber, $docDate, $job, $lines, $sums, $set. Added by hand (batch 47). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\PrintTemplates\Support\PrintLayout;
    $l = $layout['language']; $t = fn (string $key, array $v = []) => __('garage_jobs.slip.'.$key, $v, $l); $n = fn ($v) => PrintLayout::num($layout, $v);
@endphp
@section('tools')@foreach (['a5', 'thermal80', 'thermal58'] as $one) @continue($one === $paper)<a class="alt" href="{{ route('panel.garage_jobs.slip', ['garageJob' => $job, 'paper' => $one]) }}">{{ __('garage_jobs.slip.papers.'.$one) }}</a> @endforeach<a class="alt" href="{{ route('panel.garage_jobs.show', $job) }}">{{ __('garage_jobs.one', ['n' => $job->number()]) }}</a>@endsection
@section('stamp')@if ($job->state === 'cancelled')<div class="stamp">{{ __('garage_jobs.steps.cancelled', [], $l) }}</div>@endif @endsection
@section('body')
    <p style="font-weight:700;font-size:1.3em;margin:2px 0">{{ __('garage_jobs.one', ['n' => $n($job->serial)], $l) }}</p>
    <table>
        <tr class="big"><td>{{ $t('vehicle') }}</td><td>{{ $job->vehicle?->paperLabel($l) }}</td></tr>
        <tr><td>{{ $t('kind') }}</td><td>{{ $job->vehicle?->about($l) }}</td></tr>
        <tr><td>{{ $t('customer') }}</td><td>{{ $job->name() }}</td></tr>
        @if ($job->km !== null)<tr><td>{{ $t('km') }}</td><td>{{ $t('km_value', ['km' => $n(number_format($job->km))]) }}</td></tr>@endif
        <tr><td>{{ $t('taken') }}</td><td>{{ $n($job->taken_at->setTimezone('Asia/Dhaka')->format('d-m-Y H:i')) }}</td></tr>
        @if ($job->problems->isNotEmpty())<tr><td>{{ $t('problems') }}</td><td>@foreach ($job->problems as $problem){{ $n($loop->iteration) }}. {{ $problem->words }}@unless ($loop->last)<br>@endunless @endforeach</td></tr>@endif
        @if ($job->inside)<tr><td>{{ $t('inside') }}</td><td>{{ $job->inside }}</td></tr>@endif
        @if ($job->marks)<tr><td>{{ $t('marks') }}</td><td>{{ $job->marks }}</td></tr>@endif
        @if ($job->fuel)<tr><td>{{ $t('fuel') }}</td><td>{{ $job->fuel }}</td></tr>@endif
        @if ($sums['pays'] > 0)<tr class="big"><td>{{ $t('estimate') }}</td><td>{{ PrintLayout::money($layout, $sums['pays']) }}@if ($sums['open'] > 0) ({{ $t('estimate_open') }})@endif</td></tr>@endif
        @if ($job->promised_on)<tr class="big"><td>{{ $t('promised') }}</td><td>{{ $n($job->promised_on->format('d-m-Y')) }}</td></tr>@endif
    </table>
    <p style="margin-top:10px">{{ $t('keep') }}</p>
    @if (filled($set['slip_words']))<p style="white-space:pre-line">{{ $set['slip_words'] }}</p>@endif
@endsection
