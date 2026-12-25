{{-- M54.06 The account of one member for a month. Needs $account (MemberAccount::of); $whole = also the bazar by day and the money. Added by hand (batch 33). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\MessMoney\Support\MemberAccount; use App\Modules\MessMoney\Support\Months;
    $w = fn (string $k, array $v = []) => __('mess_money.mine.'.$k, $v); $r = $account['row'];
@endphp
@if ($r === null)<p class="text-gray-600">{{ $w('none') }}</p>
@else
    <p class="text-lg">{{ $w('balance') }}: @include('mess_money::partials.balance', ['paisa' => $r['balance']])</p>
    @unless ($account['closed'])<p class="help">{{ $w('so_far') }}</p>@endunless
    <dl class="mt-2 divide-y divide-gray-100 text-sm">
        <div class="flex justify-between gap-3 py-1.5"><dt>{{ $w('meals') }}@if ($r['guest'] > 0) <span class="text-gray-600">({{ $w('guest', ['n' => MemberAccount::meals($r['guest'])]) }})</span>@endif</dt><dd>{{ MemberAccount::meals($r['units']) }}</dd></div>
        <div class="flex justify-between gap-3 py-1.5"><dt>{{ $w('rate') }}</dt><dd>{{ $account['rate_paisa'] === null ? '-' : Money::show($account['rate_paisa']) }}</dd></div>
        @foreach ($account['parts'] as $p)<div class="flex justify-between gap-3 py-1.5"><dt>{{ $p['name'] }} <span class="text-xs text-gray-600">{{ __('mess_money.ways.names.'.$p['way']) }}</span></dt><dd>{{ Money::signed($p['paisa']) }}</dd></div>@endforeach
        <div class="flex justify-between gap-3 py-1.5 font-semibold"><dt>{{ $w('share') }}</dt><dd>{{ Money::signed($r['share']) }}</dd></div>
        @if ($r['earlier'] !== 0)<div class="flex justify-between gap-3 py-1.5"><dt>{{ $w('earlier') }}</dt><dd>{{ MemberAccount::said($r['earlier']) }}</dd></div>@endif
        <div class="flex justify-between gap-3 py-1.5"><dt>{{ $w('given') }}</dt><dd>{{ Money::signed($r['given']) }}</dd></div>
        @foreach (['own_cost', 'back', 'other'] as $k)@if ($r[$k] !== 0)<div class="flex justify-between gap-3 py-1.5"><dt>{{ $w($k) }}</dt><dd>{{ Money::signed($r[$k]) }}</dd></div>@endif @endforeach
    </dl>
@endif
@if ($whole ?? false)
    @if ($account['moves'] !== [])<h3 class="mt-4 font-semibold">{{ $w('moves') }}</h3>
        <ul class="divide-y divide-gray-100 text-sm">@foreach ($account['moves'] as $m)<li class="flex justify-between gap-3 py-1.5"><span>{{ Months::day($m['day']) }} · {{ __('mess_money.money.kinds.'.$m['type']) }}</span><span>{{ Money::show($m['paisa']) }}</span></li>@endforeach</ul>@endif
    @if ($account['bazar'] !== [])<details class="mt-4"><summary class="cursor-pointer font-semibold">{{ $w('bazar') }}: {{ Money::signed(array_sum(array_column($account['bazar'], 'paisa'))) }}</summary><p class="help">{{ $w('bazar_help') }}</p>
        <ul class="divide-y divide-gray-100 text-sm">@foreach ($account['bazar'] as $b)<li class="flex justify-between gap-3 py-1.5"><span>{{ Months::day($b['day']) }}</span><span>{{ Money::signed($b['paisa']) }}</span></li>@endforeach</ul>
        <p class="mt-1 text-sm text-gray-600">{{ __('mess_money.rate.meals') }}: {{ MemberAccount::meals($account['units']) }}</p></details>@endif
@endif
