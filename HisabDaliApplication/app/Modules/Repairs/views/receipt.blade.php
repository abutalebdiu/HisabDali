{{-- M63.03 The receipt when the thing goes back: parts, work, paid, left, the warranty of the repair; no mobile. Needs $layout, $paper, $title, $docNumber, $docDate, $bill, $lines, $ticket, $money. Added by hand (batch 38). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\PrintTemplates\Support\PrintLayout; use App\Support\Display;
    $l = $layout['language']; $t = fn (string $key, array $v = []) => __('repairs.'.$key, $v, $l); $cash = fn (int $paisa) => PrintLayout::money($layout, $paisa); $n = fn ($v) => PrintLayout::num($layout, $v);
    $off = (int) $lines->sum('discount_paisa'); $vat = (int) ($bill->voucher?->metaValue('vat_total_paisa') ?? 0);
@endphp
@section('tools')<a class="alt" href="{{ route('panel.repairs.receipt', ['repairBill' => $bill, 'paper' => $paper === 'a5' ? 'thermal80' : 'a5']) }}">{{ __('repairs.slip.papers.'.($paper === 'a5' ? 'thermal80' : 'a5')) }}</a> <a class="alt" href="{{ route('panel.repairs.show', $ticket) }}">{{ __('repairs.one', ['n' => $ticket->number()]) }}</a>@endsection
@section('stamp')@unless ($bill->stands())<div class="stamp">{{ $t('show.gone') }}</div>@endunless @endsection
@section('body')
    <p style="margin:2px 0">{{ $t('slip.customer') }}: {{ $ticket->name() }} · {{ $t('one', ['n' => $n($ticket->serial)]) }}</p>
    <p style="margin:2px 0">{{ $ticket->thing($l) }}@if ($ticket->imei) · {{ $ticket->imei }}@endif</p>
    @if ($ticket->failed())<p style="font-weight:700">{{ $t('receipt.failed') }}</p>@endif
    @if ($lines->isEmpty())<p>{{ $t('receipt.nothing') }}</p>
    @else
        <table><tbody>@foreach ($lines as $line)<tr><td>{{ $line->description }}@if ((float) $line->qty != 1.0) × {{ $n(rtrim(rtrim((string) $line->qty, '0'), '.')) }}@endif</td><td class="num">{{ $cash((int) $line->amount_paisa) }}</td></tr>@endforeach</tbody></table>
        <table class="totals">@if ($off > 0)<tr><td>{{ $t('receipt.discount') }}</td><td class="num">- {{ $cash($off) }}</td></tr>@endif @if ($vat > 0)<tr><td>{{ $t('receipt.vat') }}</td><td class="num">{{ $cash($vat) }}</td></tr>@endif
            <tr class="big"><td>{{ $t('receipt.total') }}</td><td class="num">{{ $cash($money['total']) }}</td></tr><tr><td>{{ $t('receipt.paid') }}</td><td class="num">{{ $cash(min($money['paid'], $money['total'])) }}</td></tr><tr class="big"><td>{{ $t('receipt.due') }}</td><td class="num">{{ $cash($money['due']) }}</td></tr></table>
    @endif
    @if ($ticket->warranty_until)<p style="font-weight:700">{{ $t('receipt.warranty', ['day' => $n($ticket->warranty_until->format('d-m-Y'))]) }}</p>@endif
@endsection
