{{-- M45.05 A running bill on paper, on the business's own print sheet: what the client is asked for, or what was passed. Needs $layout, $title, $docNumber, $docDate, $bill, $project, $worth, $rate. Added by hand (batch 28). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\ConBills\Support\Bills; use App\Modules\PrintTemplates\Support\PrintLayout; use App\Modules\StaffLeaving\Support\MoneyWords;
    $l = $layout['language']; $t = fn (string $k) => __('con_bills.paper.'.$k, [], $l); $m = fn (int $p) => PrintLayout::money($layout, $p); $d = fn ($day) => PrintLayout::date($layout, $day); $n = fn ($v) => PrintLayout::num($layout, $v);
    $done = $bill->isCertified(); $keep = $done ? $bill->retention_paisa : Bills::retentionOf($project, $worth['this']); $pay = $done ? $bill->payable() : $worth['this'] - $keep;
    $percent = $rate ? ' ('.$n(rtrim(rtrim(number_format($rate / 100, 2, '.', ''), '0'), '.')).'%)' : '';
@endphp
@section('tools')<a class="alt" href="{{ route('panel.con_bills.show', $bill) }}">{{ $t('to_bill') }}</a>@endsection
@if (in_array($bill->state, ['draft', 'cancelled'], true)) @section('stamp')<div class="stamp">{{ $t($bill->state) }}</div>@endsection @endif
@section('body')
    <p class="center" style="margin:0 0 6px;font-weight:600">{{ $bill->label($l) }}</p>
    <table>
        <tr><td>{{ $t('client') }}</td><td style="font-weight:600">{{ $project->party->name }}</td></tr>
        <tr><td>{{ $t('work') }}</td><td>{{ $project->name }}</td></tr>
        @if ($project->placeText() !== '')<tr><td>{{ $t('site') }}</td><td>{{ $project->placeText() }}</td></tr>@endif
        @if ($project->work_order_no)<tr><td>{{ $t('work_order') }}</td><td>{{ $project->work_order_no }}</td></tr>@endif
        @if ($project->tender_no)<tr><td>{{ $t('tender') }}</td><td>{{ $project->tender_no }}</td></tr>@endif
        @if ($project->contract_paisa)<tr><td>{{ $t('contract') }}</td><td>{{ $m($project->contract_paisa) }}</td></tr>@endif
        @if ($bill->from_day || $bill->to_day)<tr><td>{{ $t('period') }}</td><td>{{ $bill->from_day ? $d($bill->from_day) : '' }} – {{ $bill->to_day ? $d($bill->to_day) : '' }}</td></tr>@endif
        @if ($bill->client_ref)<tr><td>{{ $t('ref') }}</td><td>{{ $bill->client_ref }}</td></tr>@endif
    </table>
    @if ($bill->lines->isNotEmpty())
        <table class="grid"><tr><th>{{ $t('no') }}</th><th>{{ __('con_bills.fields.what', [], $l) }}</th><th class="num">{{ __('con_bills.fields.quantity', [], $l) }}</th><th class="num">{{ __('con_bills.fields.rate', [], $l) }}</th><th class="num">{{ __('con_bills.fields.amount', [], $l) }}</th></tr>
            @foreach ($bill->lines as $line)<tr><td>{{ $n($line->no) }}</td><td>{{ $line->what }}</td><td class="num">{{ $n(rtrim(rtrim((string) $line->quantity, '0'), '.')) }} {{ $line->unit }}</td><td class="num">{{ $m($line->rate_paisa) }}</td><td class="num">{{ $m($line->amount_paisa) }}</td></tr>@endforeach</table>
    @endif
    <table>
        @if ($worth['before'] > 0)<tr><td>{{ $t('upto') }}</td><td class="num">{{ $m($worth['upto']) }}</td></tr><tr><td>{{ $t('before') }}</td><td class="num">− {{ $m($worth['before']) }}</td></tr>@endif
        <tr class="big"><td>{{ $t('this') }}</td><td class="num">{{ $m($worth['this']) }}</td></tr>
        @if ($keep > 0)<tr><td>{{ $t('retention') }}{{ $done ? '' : $percent }}</td><td class="num">− {{ $m($keep) }}</td></tr>@endif
        @if ($done && $bill->advance_paisa > 0)<tr><td>{{ $t('advance') }}</td><td class="num">− {{ $m($bill->advance_paisa) }}</td></tr>@endif
        @if ($done && $bill->other_paisa > 0)<tr><td>{{ $bill->other_words ?: $t('other') }}</td><td class="num">− {{ $m($bill->other_paisa) }}</td></tr>@endif
        <tr class="totals big"><td>{{ $t('payable') }}</td><td class="num">{{ $m($pay) }}</td></tr>
    </table>
    <p style="margin-top:8px">{{ $t('in_words') }}: {{ MoneyWords::of($pay, $l) }}</p>
    <p class="muted" style="margin-top:4px">{{ $t('after_tax') }}</p>
@endsection
