{{-- M54.06 The account of one member for a month on paper: only the own figures. Needs $layout, $member, $account. Added by hand (batch 33). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\MessMoney\Support\MemberAccount;
    $w = fn (string $k) => __('mess_money.mine.'.$k); $r = $account['row'];
@endphp
@section('body')
    <p>{{ __('mess_money.fields.member') }}: <strong>{{ $member->name() }}</strong></p>
    @if ($r === null)<p>{{ $w('none') }}</p>
    @else
        <table class="grid"><tbody>
            <tr><td>{{ $w('meals') }}</td><td class="num">{{ MemberAccount::meals($r['units']) }}</td></tr><tr><td>{{ $w('rate') }}</td><td class="num">{{ $account['rate_paisa'] === null ? '-' : Money::show($account['rate_paisa']) }}</td></tr>
            @foreach ($account['parts'] as $p)<tr><td>{{ $p['name'] }}</td><td class="num">{{ Money::signed($p['paisa']) }}</td></tr>@endforeach
            <tr class="big"><td>{{ $w('share') }}</td><td class="num">{{ Money::signed($r['share']) }}</td></tr>
            @if ($r['earlier'] !== 0)<tr><td>{{ $w('earlier') }}</td><td class="num">{{ MemberAccount::said($r['earlier']) }}</td></tr>@endif
            <tr><td>{{ $w('given') }}</td><td class="num">{{ Money::signed($r['given']) }}</td></tr>
            @foreach (['own_cost', 'back', 'other'] as $k)@if ($r[$k] !== 0)<tr><td>{{ $w($k) }}</td><td class="num">{{ Money::signed($r[$k]) }}</td></tr>@endif @endforeach
            <tr class="big"><td>{{ $w('balance') }}</td><td class="num">{{ MemberAccount::said($r['balance']) }}</td></tr>
        </tbody></table>
        @unless ($account['closed'])<p class="muted">{{ $w('so_far') }}</p>@endunless
    @endif
@endsection
