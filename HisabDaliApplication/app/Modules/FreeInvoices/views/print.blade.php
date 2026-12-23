{{-- M47.02 An invoice on paper, on the business's own print sheet, in the language of the invoice; the browser prints it or keeps it as a PDF. Needs $layout, $title, $docNumber, $docDate, $invoice, $client, $stand, $pay. Added by hand (batch 29). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\FreeInvoices\Support\InvoiceWords; use App\Modules\FreeProjects\Support\Fx; use App\Modules\Ledger\Support\Money; use App\Modules\PrintTemplates\Support\PrintLayout; use App\Modules\StaffLeaving\Support\MoneyWords;
    $l = $layout['language']; $c = $invoice->currency; $t = fn (string $k, array $v = []) => __('free_invoices.paper.'.$k, $v, $l); $m = fn (int $minor) => Fx::showFull($minor, $c, $l); $n = fn ($v) => PrintLayout::num($layout, $v);
    $taka = $invoice->show_taka && $invoice->total_paisa !== null ? InvoiceWords::in($l, fn () => $t('taka_at', ['amount' => Money::show($invoice->total_paisa), 'rate' => Fx::showRate((string) $invoice->rate, $c)])) : null;
@endphp
@section('tools')<a class="alt" href="{{ route('panel.free_invoices.show', $invoice) }}">{{ __('free_invoices.paper.to_invoice') }}</a><p class="muted">{{ __('free_invoices.paper.pdf') }}</p>@endsection
@if (! $invoice->isIssued()) @section('stamp')<div class="stamp">{{ $t($invoice->state) }}</div>@endsection @endif
@section('body')
    <table>
        <tr><td style="width:55%"><span class="muted">{{ $t('to') }}</span><br><strong>{{ $invoice->party->name }}</strong>@if (filled($client->bill_address))<br><span style="white-space:pre-line">{{ $client->bill_address }}</span>@endif @if (filled($client->country))<br>{{ $client->country }}@endif @if (filled($client->email))<br>{{ $client->email }}@endif @if (filled($client->tax_no))<br>{{ $t('tax_no') }}: {{ $client->tax_no }}@endif</td>
            <td>@if ($invoice->project)<span class="muted">{{ $t('project') }}</span><br>{{ $invoice->project->name }}<br>@endif @if ($invoice->due_on)<span class="muted">{{ $t('due_on') }}</span><br>{{ InvoiceWords::date($invoice->due_on, $l) }}@endif</td></tr>
    </table>
    <table class="grid"><tr><th>{{ $t('no') }}</th><th>{{ $t('words') }}</th><th class="num">{{ $t('qty') }}</th><th class="num">{{ $t('price') }}</th><th class="num">{{ $t('amount') }}</th></tr>
        @foreach ($invoice->lines as $line)<tr><td>{{ $n($line->no) }}</td><td>{{ $line->words }}</td><td class="num">{{ $n($line->qtyText()) }}</td><td class="num">{{ $m($line->price_minor) }}</td><td class="num">{{ $m($line->amount_minor) }}</td></tr>@endforeach</table>
    <table>
        @if ($invoice->discount_minor > 0)<tr><td class="num">{{ $t('subtotal') }}</td><td class="num">{{ $m($invoice->subtotal_minor) }}</td></tr><tr><td class="num">{{ $t('discount') }}</td><td class="num">− {{ $m($invoice->discount_minor) }}</td></tr>@endif
        <tr class="totals big"><td class="num">{{ $t('total') }}</td><td class="num">{{ $m($invoice->total_minor) }}</td></tr>
        @if ($taka)<tr><td class="num">{{ $t('taka') }}</td><td class="num">{{ $taka }}</td></tr>@endif
        @if ($stand['paid_minor'] > 0)<tr><td class="num">{{ $t('paid') }}</td><td class="num">{{ $m($stand['paid_minor']) }}</td></tr><tr class="big"><td class="num">{{ $t('due') }}</td><td class="num">{{ $m($stand['due_minor']) }}</td></tr>@endif
    </table>
    @unless ($invoice->isForeign())<p style="margin-top:8px">{{ $t('in_words') }}: {{ MoneyWords::of($invoice->total_minor, $l) }}</p>@endunless
    @if ($invoice->note)<p style="margin-top:10px;white-space:pre-line">{{ $invoice->note }}</p>@endif
    @if ($pay !== '')<div style="margin-top:14px"><strong>{{ $t('pay') }}</strong><p style="margin:2px 0 0;white-space:pre-line">{{ $pay }}</p></div>@endif
@endsection
