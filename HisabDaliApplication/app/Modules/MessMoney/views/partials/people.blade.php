{{-- M54.04 Everybody in a month: what he gets or owes, and how it comes about. Needs $book and $month. Added by hand (batch 33). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\MessMoney\Support\MemberAccount; use App\Modules\MessMoney\Support\MonthBook; use App\Modules\MessMoney\Support\Months;
    $c = fn (string $k) => __('mess_money.rate.cols.'.$k); $names = collect($book['costs'])->mapWithKeys(fn ($h) => [$h['id'] => MonthBook::head($h)])->all();
@endphp
<ul class="card divide-y divide-gray-100 !p-0">@foreach ($book['people'] as $p)
    <li><details><summary class="flex cursor-pointer items-start justify-between gap-3 px-4 py-3"><span><span class="font-medium">{{ $p['name'] }}</span><span class="block text-xs text-gray-600">{{ $p['here'] ? $c('meals').' '.MemberAccount::meals($p['units']) : __('mess_money.rate.away') }}@if ($p['left_on'] !== null) · {{ __('mess_money.rate.left', ['day' => Months::day($p['left_on'])]) }}@endif</span></span>@include('mess_money::partials.balance', ['paisa' => $p['balance']])</summary>
        <dl class="space-y-1 bg-gray-50 px-4 py-3 text-sm">
            @foreach ($p['parts'] as $id => $paisa)<div class="flex justify-between gap-3"><dt>{{ $names[$id] ?? '' }}</dt><dd>{{ Money::signed($paisa) }}</dd></div>@endforeach
            <div class="flex justify-between gap-3 font-semibold"><dt>{{ $c('share') }}</dt><dd>{{ Money::signed($p['share']) }}</dd></div>
            @if ($p['earlier'] !== 0)<div class="flex justify-between gap-3"><dt>{{ $c('earlier') }}</dt><dd>{{ MemberAccount::said($p['earlier']) }}</dd></div>@endif
            @foreach (['given', 'own_cost', 'back', 'other'] as $k)@if ($p[$k] !== 0 || $k === 'given')<div class="flex justify-between gap-3"><dt>{{ $c($k) }}</dt><dd>{{ Money::signed($p[$k]) }}</dd></div>@endif @endforeach
            @if ($p['member_id'] !== null)<p class="pt-1"><a class="underline" href="{{ route('panel.mess_months.member', [$month, $p['member_id']]) }}">{{ __('mess_money.months.one') }}</a></p>@endif
        </dl></details></li>
@endforeach</ul>
