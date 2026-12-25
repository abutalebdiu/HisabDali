{{-- M55.05 The last account on A4, with lines for both to sign; a draft while nothing is written. Needs $layout, $tenancy, $done, $s. Added by hand (batch 34). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\PrintTemplates\Support\PrintLayout; use App\Modules\RentTerms\Support\TermWords; use App\Support\Display;
    $m = fn (int $p) => PrintLayout::money($layout, $p); $w = fn (string $k, array $with = []) => __('rent_advances.settle.'.$k, $with, $layout['language']);
    $rows = $done ? ['held' => $done['held'], ($done['due'] < 0 ? 'ahead' : 'due') => abs($done['due']), 'use' => $done['used'], 'given' => $done['back'], 'taken' => $done['taken'], 'rest_back' => $done['held_after'] + max(0, -$done['due_after']), 'rest_more' => max(0, $done['due_after'])]
        : ['held' => $s['held'], ($s['due'] < 0 ? 'ahead' : 'due') => abs($s['due']), 'use' => $s['use'], 'rest_back' => $s['back'], 'rest_more' => $s['more']];
@endphp
@section('tools')<a class="alt" href="{{ route('panel.rent_advances.settle', $tenancy) }}">{{ __('rent_agreements.back') }}</a>@endsection
@section('stamp')@if (! $done)<div class="stamp">{{ $w('draft') }}</div>@endif @endsection
@section('body')
    <table class="grid">
        <tr><th style="width:55%">{{ __('rent_advances.receipt.tenant') }}</th><td>{{ $tenancy->party?->name }}</td></tr><tr><th>{{ __('rent_advances.receipt.unit') }}</th><td>{{ $tenancy->unit->fullLabel() }}</td></tr>
        <tr><th>{{ $w('stay') }}</th><td>{{ $tenancy->isNow() ? __('rent_tenants.from', ['date' => Display::date($tenancy->from_on)]) : __('rent_tenants.between', ['from' => Display::date($tenancy->from_on), 'until' => Display::date($tenancy->until_on)]) }}</td></tr>
    </table>
    @if (! $done && $s['open'] !== [])<table class="grid"><thead><tr><th>{{ $w('bills') }}</th><th class="num">{{ $w('left') }}</th></tr></thead><tbody>@foreach ($s['open'] as $o)<tr><td>{{ $w('bill', ['month' => TermWords::month($o['month'])]) }}</td><td class="num">{{ $m((int) $o['left']) }}</td></tr>@endforeach</tbody></table>@endif
    <table class="grid">@foreach ($rows as $k => $p)@if ($p > 0 || in_array($k, ['held', 'due'], true))<tr @class(['big' => in_array($k, ['given', 'taken', 'rest_back', 'rest_more'], true)])><td style="width:55%">{{ $w($k) }}</td><td class="num">{{ $m($p) }}</td></tr>@endif @endforeach</table>
    @if ($s['missing'] !== [])<p class="muted">{{ $w('missing') }}: {{ implode(', ', array_map(TermWords::month(...), $s['missing'])) }}</p>@endif
    <p>{{ $w('agree') }}</p>
    <div class="signatures"><div>{{ __('rent_agreements.paper.sign_owner') }}</div><div>{{ __('rent_agreements.paper.sign_tenant') }}</div></div>
@endsection
