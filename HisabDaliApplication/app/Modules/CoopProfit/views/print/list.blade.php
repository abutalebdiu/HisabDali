{{-- M49.05 How the profit is shared, for the meeting (A4). Needs what ProfitController::paper gives. Added by hand (batch 31). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\PrintTemplates\Support\PrintLayout;
    $lang = $layout['language']; $t = fn (string $k, array $v = []) => __('coop_profit.'.$k, $v, $lang); $m = fn (int $p) => PrintLayout::money($layout, $p); $n = fn ($v) => $v ? PrintLayout::num($layout, $v) : '';
    $shares = in_array($share->way, ['shares', 'both'], true); $savings = in_array($share->way, ['savings', 'both'], true); $any = $parts->filter(fn ($p) => $p->paisa > 0 || $p->changed); $hasWhy = $any->contains(fn ($p) => $p->changed); $span = 2 + ($shares ? 1 : 0) + ($savings ? 1 : 0);
@endphp
@section('head')<style>table.grid { font-size: 12.5px; } table.grid tr { page-break-inside: avoid; }</style>@endsection
@section('tools')<a class="alt" href="{{ $back }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('body')
    <p class="muted center">{{ $share->isBooked() ? $t('paper.decided', ['date' => PrintLayout::date($layout, $share->decided_on)]) : $t('paper.draft') }}</p>
    <table>@foreach (['profit', 'reserve', 'bad', 'dev', 'other', 'losses', 'members'] as $k)@continue($sums[$k] === 0 && ! in_array($k, ['profit', 'members'], true))<tr @class(['totals big' => $k === 'members'])><td>{{ $t('parts.'.$k) }}@if ($k === 'other' && $share->other_name): {{ $share->other_name }}@endif</td><td class="num">{{ $m($sums[$k]) }}</td></tr>@endforeach</table>
    @if ($sums['members'] > 0)
        <p style="margin:10px 0 4px"><strong>{{ $t('paper.way') }}:</strong> {{ $t('way.ways.'.$share->way) }}@if ($share->way === 'both') ({{ $n($share->shares_bp / 100) }}% + {{ $n((10000 - $share->shares_bp) / 100) }}%)@endif @if ($shares) · {{ $t('way.'.$share->shares_by) }}@endif</p>
        <table class="grid"><thead><tr><th>{{ $t('columns.number') }}</th><th>{{ $t('columns.name') }}</th>@if ($shares)<th class="num">{{ $t('columns.'.($share->shares_by === 'end' ? 'shares' : 'share_months')) }}</th>@endif @if ($savings)<th class="num">{{ $t('columns.saving') }}</th>@endif<th class="num">{{ $t('columns.paisa') }}</th>@if ($hasWhy)<th>{{ $t('columns.why') }}</th>@endif</tr></thead>
            <tbody>@foreach ($any as $p)<tr><td>{{ $n($p->number) }}</td><td>{{ $p->name }}</td>@if ($shares)<td class="num">{{ $n($share->shares_by === 'end' ? $p->shares : $p->share_months) }}</td>@endif @if ($savings)<td class="num">{{ $m($p->saving) }}</td>@endif<td class="num">{{ $m($p->paisa) }}</td>@if ($hasWhy)<td>{{ $p->why }}</td>@endif</tr>@endforeach</tbody>
            <tfoot><tr class="big"><td colspan="{{ $span }}">{{ $t('paper.total') }}</td><td class="num">{{ $m((int) $any->sum('paisa')) }}</td>@if ($hasWhy)<td></td>@endif</tr></tfoot></table>
    @endif
    <div class="signatures"><div>{{ $t('paper.president') }}</div><div>{{ $t('paper.secretary') }}</div><div>{{ $t('paper.treasurer') }}</div></div>
@endsection
