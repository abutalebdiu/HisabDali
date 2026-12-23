{{-- M45.05 Receipt for a client's money, or for an advance he got back, on the business's own print sheet. Needs $layout, $title, $docNumber, $docDate, $entry, $back, $papers. Added by hand (batch 29). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\PrintTemplates\Support\PrintLayout; use App\Modules\StaffLeaving\Support\MoneyWords;
    $l = $layout['language']; $t = fn (string $k) => __('con_bills.receipt.'.$k, [], $l); $m = fn (int $p) => PrintLayout::money($layout, $p); $n = fn ($v) => PrintLayout::num($layout, $v); $project = $entry->project;
    // In words the money that changed hands; when all of it was taken off, the whole sum.
    $words = $entry->cash_paisa > 0 ? $entry->cash_paisa : $entry->amount_paisa; $cuts = $entry->amount_paisa !== $entry->cash_paisa;
@endphp
@section('tools')
    @foreach ($papers as $p) @if ($p !== $layout['paper'])<a class="alt" href="{{ route('panel.con_bills.money.print', [$entry, 'paper' => $p]) }}">{{ $t('papers.'.$p) }}</a>@endif @endforeach
    <a class="alt" href="{{ route('panel.con_bills.money.show', $entry) }}">{{ $t('to_entry') }}</a>
@endsection
@unless ($entry->stands()) @section('stamp')<div class="stamp">{{ $t('reversed') }}</div>@endsection @endunless
@section('body')
    <table>
        <tr><td>{{ $t($back ? 'to' : 'from') }}</td><td class="num" style="white-space:normal;font-weight:600">{{ $project->party->name }}</td></tr>
        <tr><td>{{ $t('work') }}</td><td class="num" style="white-space:normal">{{ $project->name }}</td></tr>
        <tr><td>{{ $t('for') }}</td><td class="num" style="white-space:normal">{{ $entry->kindLabel($l) }}@foreach ($entry->payments as $payment)<br>{{ $payment->bill->label($l) }}: {{ $m($payment->amount_paisa) }}@endforeach</td></tr>
        @if ($entry->note)<tr><td>{{ $t('note') }}</td><td class="num" style="white-space:normal">{{ $entry->note }}</td></tr>@endif
        @if ($cuts)<tr class="totals"><td>{{ $t('whole') }}</td><td class="num">{{ $m($entry->amount_paisa) }}</td></tr>
        @foreach ($entry->deductions as $cut)<tr><td>{{ $t($cut->kind) }}@if ($cut->paper_no) <span class="muted">({{ $n($cut->paper_no) }})</span>@endif</td><td class="num">− {{ $m($cut->amount_paisa) }}</td></tr>@endforeach
        @if ($entry->retention_paisa > 0)<tr><td>{{ $t('retention') }}</td><td class="num">− {{ $m($entry->retention_paisa) }}</td></tr>@endif
        @if ($entry->other_paisa > 0)<tr><td>{{ $entry->other_words ?: $t('other') }}</td><td class="num">− {{ $m($entry->other_paisa) }}</td></tr>@endif
        @endif
        <tr class="totals big"><td>{{ $t($back ? 'given' : 'received') }}</td><td class="num">{{ $m($entry->cash_paisa) }}</td></tr>
    </table>
    <p style="margin-top:8px">{{ $t($entry->cash_paisa > 0 ? 'in_words' : 'whole_in_words') }}: {{ MoneyWords::of($words, $l) }}</p>
@endsection
