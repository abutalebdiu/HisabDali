{{-- M49.04 A page of the passbook, A5 or A4: a period, or only what is new since the last print. Needs what PassbookController::paper gives. Added by hand (batch 30). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\PrintTemplates\Support\PrintLayout; use Illuminate\Support\Carbon;
    $l = $layout['language']; $t = fn (string $k) => __('coop_passbook.paper.'.$k, [], $l); $c = fn (string $k) => __('coop_passbook.'.$k, [], $l); $n = fn ($v) => PrintLayout::num($layout, $v); $d = fn ($v) => PrintLayout::date($layout, $v);
    $m = fn (int $p) => $p === 0 ? '' : ($p < 0 ? '−' : '').PrintLayout::money($layout, abs($p)); $z = fn (int $p) => ($p < 0 ? '−' : '').PrintLayout::money($layout, abs($p));
    // A5 is narrow: what nobody has is left out.
    $all = $book['lines']; $hasShare = $book['after']['share'] !== 0 || $all->contains(fn ($r) => $r->share !== 0); $hasFees = $all->contains(fn ($r) => $r->fee !== 0 || $r->fine !== 0); $hasLoan = $loans && ($book['before']['loan'] !== 0 || $all->contains(fn ($r) => $r->loan_out !== 0 || $r->loan_in !== 0)); $hasProfit = ($book['before']['profit'] ?? 0) !== 0 || $all->contains(fn ($r) => $r->profit !== 0);
@endphp
@section('head')<style>.paper-a5 table.grid { font-size: 10.5px; } .paper-a5 table.grid td, .paper-a5 table.grid th { padding: 2px 3px; } .tools form { display: inline; }</style>@endsection
@section('tools')
    @foreach (['a5', 'a4'] as $p) @if ($p !== $layout['paper'])<a class="alt" href="{{ route('panel.coop_passbook.print', [$party, 'paper' => $p, ...$query]) }}">{{ $t('papers.'.$p) }}</a>@endif @endforeach
    <a class="alt" href="{{ route('panel.coop_passbook.show', $party) }}">{{ __('coop_passbook.paper.member_page') }}</a>
    @if ($mark)<form method="POST" action="{{ route('panel.coop_passbook.printed', $party) }}">@csrf<input type="hidden" name="until" value="{{ $book['last'] }}"><button type="submit">{{ __('coop_passbook.paper.mark') }}</button></form>@endif
@endsection
@section('body')
    <p style="margin:0 0 4px">{{ $t('member') }}: <strong>{{ $party->name }}</strong>@if ($number) · {{ $t('number') }}: <strong>{{ $n($number) }}</strong>@endif @if ($row->guardian) · {{ $t('guardian') }}: {{ $row->guardian }}@endif @if ($row->group) · {{ $t('group') }}: {{ $row->group->name }}@endif</p>
    <p class="muted" style="margin:0 0 4px">{{ $new ? $t('new') : $t('period').': '.$d($period->from).' – '.$d($period->to) }}</p>
    @if ($all->isEmpty() && $new)<p>{{ $c('nothing_new') }}</p>
    @else
        <table class="grid"><thead><tr><th>{{ $t('day') }}</th><th>{{ $t('words') }}</th><th class="num">{{ $t('in') }}</th><th class="num">{{ $t('out') }}</th><th class="num">{{ $c('saving') }}</th>@if ($hasShare)<th class="num">{{ $c('share') }}</th>@endif @if ($hasFees)<th class="num">{{ $t('fees') }}</th>@endif @if ($hasLoan)<th class="num">{{ $t('loan_out') }}</th><th class="num">{{ $t('loan_in') }}</th><th class="num">{{ $t('loan_left') }}</th>@endif @if ($hasProfit)<th class="num">{{ $t('profit') }}</th>@endif</tr></thead><tbody>
            <tr><td></td><td>{{ $c('before') }}</td><td></td><td></td><td class="num">{{ $z($book['before']['saving']) }}</td>@if ($hasShare)<td class="num">{{ $z($book['before']['share']) }}</td>@endif @if ($hasFees)<td></td>@endif @if ($hasLoan)<td></td><td></td><td class="num">{{ $z($book['before']['loan']) }}</td>@endif @if ($hasProfit)<td class="num">{{ $z($book['before']['profit']) }}</td>@endif</tr>
            @foreach ($all as $r)<tr><td style="white-space:nowrap">{{ $d(Carbon::parse($r->day)) }}</td><td>{{ $r->words }}</td><td class="num">{{ $m($r->saving_in) }}</td><td class="num">{{ $m($r->saving_out) }}</td><td class="num">{{ $z($r->saving) }}</td>@if ($hasShare)<td class="num">{{ $m($r->share) }}</td>@endif @if ($hasFees)<td class="num">{{ $m($r->fee + $r->fine) }}</td>@endif @if ($hasLoan)<td class="num">{{ $m($r->loan_out) }}</td><td class="num">{{ $m($r->loan_in) }}</td><td class="num">{{ $z($r->loan) }}</td>@endif @if ($hasProfit)<td class="num">{{ $m($r->profit) }}</td>@endif</tr>@endforeach
            <tr class="big"><td></td><td>{{ $c('after') }}</td><td></td><td></td><td class="num">{{ $z($book['after']['saving']) }}</td>@if ($hasShare)<td class="num">{{ $z($book['after']['share']) }}</td>@endif @if ($hasFees)<td></td>@endif @if ($hasLoan)<td></td><td></td><td class="num">{{ $z($book['after']['loan']) }}</td>@endif @if ($hasProfit)<td class="num">{{ $z($book['after']['profit']) }}</td>@endif</tr>
        </tbody></table>
    @endif
    @if ($hasLoan)<p class="muted">{{ $t('loan_left') }}: {{ $c('loan_help') }}</p>@endif
    @unless ($loans)<p class="muted">{{ $c('no_loans') }}</p>@endunless
    <div class="signatures"><div>{{ $t('signed') }}</div><div>{{ $t('society') }}</div></div>
@endsection
