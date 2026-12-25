{{-- M54.06 The paper of a handover on A4 with two lines to sign on; the software signs nothing. Needs what MessManagerController::paper gives. Added by hand (batch 33). --}}
@extends('print_templates::layouts.sheet')
@php use App\Modules\Ledger\Support\Money; use App\Modules\MessPeople\Support\Handover; use App\Modules\MessPeople\Support\Open; $w = fn (string $k, array $v = []) => __('mess_people.handover.'.$k, $v); @endphp
@section('tools')<a class="alt" href="{{ route('panel.mess_manager.paper', $row) }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('body')
    <p class="center"><strong>{{ $w('from_to', ['from' => $from, 'to' => $to]) }}</strong></p>
    <table class="grid"><thead><tr><th>{{ $w('money') }}</th><th class="num">{{ $w('book') }}</th><th class="num">{{ $w('counted') }}</th><th class="num">{{ $w('difference') }}</th></tr></thead><tbody>
        @foreach ($sheet['money'] as $m)<tr><td>{{ $m['name'] }}</td><td class="num">{{ Money::signed($m['book']) }}</td><td class="num">{{ $m['counted'] === null ? $w('not_counted') : Money::show($m['counted']) }}</td><td class="num">{{ $m['counted'] === null ? '' : ($m['counted'] === $m['book'] ? $w('even') : $w($m['counted'] > $m['book'] ? 'more' : 'less', ['sum' => Money::show(abs($m['counted'] - $m['book']))])) }}@if ($m['posted']) ({{ $w('posted') }})@endif</td></tr>@endforeach</tbody></table>
    <table class="grid" style="margin-top:12px"><thead><tr><th colspan="2">{{ $w('members') }}</th></tr></thead><tbody>
        @foreach ($sheet['members'] as $m)<tr><td>{{ $m['name'] }}@unless ($m['here']) ({{ $w('left') }})@endunless</td><td class="num">@include('mess_people::partials.sum', ['sum' => $m['paisa']])</td></tr>@endforeach</tbody></table>
    @if ($sheet['open_days'] !== [])<p><strong>{{ $w('days') }}:</strong> {{ Handover::days($sheet['open_days'], 40) }}</p>@endif
    @if ($sheet['open_months'] !== [])<p><strong>{{ $w('months') }}:</strong> {{ implode(', ', array_map(Open::label(...), $sheet['open_months'])) }}</p>@endif
    @if ($sheet['bills'] !== [])<p><strong>{{ $w('bills') }}:</strong> {{ implode(', ', $sheet['bills']) }}</p>@endif
    @if (filled($sheet['words'] ?? null))<p><strong>{{ $w('words') }}:</strong> {{ $sheet['words'] }}</p>@endif
    <p class="muted">{{ $w('as_of') }}</p>
    <div class="signatures" style="margin-top:90px"><div>{{ $w('signs.from') }}<br>{{ $from }}</div><div>{{ $w('signs.to') }}<br>{{ $to }}</div></div>
@endsection
