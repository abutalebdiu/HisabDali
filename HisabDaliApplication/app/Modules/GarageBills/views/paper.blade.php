{{-- M84.03 The paper of the vehicle for the customer: the final bill, or the draft before it. No mobile, nothing of what parts cost the garage. Needs $layout, $paper, $title, $docNumber, $docDate, $job, $bill (null = draft), $rows, $sums, $money, $warranty, $next. Added by hand (batch 47). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\PrintTemplates\Support\PrintLayout;
    $l = $layout['language']; $t = fn (string $key, array $v = []) => __('garage_bills.paper.'.$key, $v, $l); $cash = fn (int $paisa) => PrintLayout::money($layout, $paisa); $n = fn ($v) => PrintLayout::num($layout, $v); $other = $paper === 'a5' ? 'thermal80' : 'a5';
@endphp
@section('tools')<a class="alt" href="{{ $bill ? route('panel.garage_bills.paper', ['garageBill' => $bill, 'paper' => $other]) : route('panel.garage_bills.draft', ['garageJob' => $job, 'paper' => $other]) }}">{{ $t('sizes.'.$other) }}</a> <a class="alt" href="{{ $bill ? route('panel.garage_bills.show', $bill) : route('panel.garage_jobs.show', $job) }}">{{ $t('job') }} {{ $n($job->serial) }}</a>@endsection
@section('stamp')@if ($bill === null)<div class="stamp">{{ $t('draft') }}</div>@elseif (! $bill->stands())<div class="stamp">{{ $t('gone') }}</div>@endif @endsection
@section('body')
    <table>
        <tr><td>{{ $t('job') }}</td><td>{{ $n($job->serial) }}</td></tr>
        <tr><td>{{ $t('customer') }}</td><td>{{ $job->name() }}</td></tr>
        <tr><td>{{ $t('vehicle') }}</td><td style="font-weight:700">{{ $job->vehicle?->paperLabel($l) }}</td></tr>
        <tr><td>{{ $t('about') }}</td><td>{{ $job->vehicle?->about($l) }}</td></tr>
        @if ($job->km !== null)<tr><td>{{ $t('km') }}</td><td>{{ $t('km_value', ['n' => $n(number_format($job->km))]) }}</td></tr>@endif
        @if ($job->problems->isNotEmpty())<tr><td>{{ $t('problems') }}</td><td>{{ $job->problems->pluck('words')->implode(', ') }}</td></tr>@endif
    </table>
    @if ($rows === [])<p>{{ $t('none') }}</p>
    @else
        @foreach (collect($rows)->groupBy('kind') as $kind => $lines)
            <p style="font-weight:700;margin:8px 0 2px">{{ __('garage_bills.kinds.'.$kind, [], $l) }}</p>
            <table><tbody>@foreach ($lines as $line)<tr><td>{{ $line['name'] }}@if ($line['qty'] !== '') × {{ $line['qty'] }}@endif</td><td class="num">{{ $line['free'] ? $t('free') : ($line['amount'] === null ? $t('no_price') : $cash((int) $line['amount'])) }}</td></tr>@endforeach</tbody></table>
        @endforeach
        <table class="totals">@if ($sums['discount'] > 0)<tr><td>{{ $t('discount') }}</td><td class="num">- {{ $cash($sums['discount']) }}</td></tr>@endif @if ($sums['vat'] > 0)<tr><td>{{ $t('vat') }}</td><td class="num">{{ $cash($sums['vat']) }}</td></tr>@endif
            <tr class="big"><td>{{ $t('total') }}</td><td class="num">{{ $cash($sums['total']) }}</td></tr>@if ($bill === null || $bill->stands())<tr><td>{{ $t('paid') }}</td><td class="num">{{ $cash($money['paid']) }}</td></tr>@if ($bill !== null)<tr class="big"><td>{{ $t('due') }}</td><td class="num">{{ $cash($money['due']) }}</td></tr>@endif @endif</table>
    @endif
    @if ($bill === null)<p style="font-weight:700">{{ $t('draft_note') }}</p>@endif
    @if ($warranty !== [])<p style="font-weight:700;margin:8px 0 2px">{{ $t('warranty') }}</p>@foreach ($warranty as $words)<p style="margin:2px 0">{{ $words }}</p>@endforeach @endif
    @if ($next !== [])<p style="font-weight:700;margin:8px 0 2px">{{ $t('next') }}</p>@foreach ($next as $words)<p style="margin:2px 0">{{ $words }}</p>@endforeach @endif
@endsection
