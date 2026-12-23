{{-- M38.03 The day of every driver as a table. Needs $rows (ArrearsList), $shown (their sums), $links (false on paper). Added by hand (batch 22). --}}
@php use App\Modules\DailyDeposits\Support\Arrears; use App\Modules\Ledger\Support\Money; $c = fn (string $k) => __('daily_arrears.columns.'.$k); $let = $shown['waived'] > 0; $off = $shown['written_off'] > 0; $else = collect($rows)->contains(fn ($r) => $r['else'] !== 0); $n = 'px-2 py-1.5 text-right whitespace-nowrap'; @endphp
<table class="w-full border-collapse text-left">
    <thead><tr class="border-b border-gray-300 align-bottom">
        <th class="px-2 py-1.5">{{ $c('driver') }}</th><th class="{{ $n }}">{{ $c('before') }}</th><th class="{{ $n }}">{{ $c('due') }}</th><th class="{{ $n }}">{{ $c('in') }}</th>
        @if ($let)<th class="{{ $n }}">{{ $c('waived') }}</th>@endif @if ($off)<th class="{{ $n }}">{{ $c('written_off') }}</th>@endif @if ($else)<th class="{{ $n }}">{{ $c('else') }}</th>@endif
        <th class="{{ $n }}">{{ $c('next') }}</th><th class="px-2 py-1.5">{{ $c('from') }}</th>
    </tr></thead>
    <tbody>
        @foreach ($rows as $r)
            <tr class="border-b border-gray-100 align-top">
                <td class="px-2 py-1.5">@if ($links && $r['driver'])<a href="{{ route('panel.daily_deposits.driver', $r['driver']) }}" class="font-medium hover:underline">{{ $r['name'] }}</a>@else<span class="font-medium">{{ $r['name'] }}</span>@endif
                    <p class="text-xs text-gray-600">{{ implode(', ', $r['vehicles']) }}@if ($r['left']) {{ __('daily_arrears.left_job') }}@endif</p>@include('daily_deposits::arrears._state')</td>
                <td class="{{ $n }}">{{ Money::signed($r['before']) }}</td><td class="{{ $n }}">{{ Money::show($r['due']) }}</td><td class="{{ $n }}">{{ Money::show($r['in'] + $r['income']) }}</td>
                @if ($let)<td class="{{ $n }}">{{ $r['waived'] ? Money::show($r['waived']) : '' }}</td>@endif @if ($off)<td class="{{ $n }}">{{ $r['written_off'] ? Money::show($r['written_off']) : '' }}</td>@endif @if ($else)<td class="{{ $n }}">{{ $r['else'] ? Money::signed($r['else']) : '' }}</td>@endif
                <td class="{{ $n }}">@include('daily_deposits::arrears._next')</td>
                <td class="px-2 py-1.5 text-xs text-gray-700">{{ Arrears::words($r['parts']) }}</td>
            </tr>
        @endforeach
    </tbody>
    <tfoot><tr class="border-t border-gray-300 font-semibold">
        <td class="px-2 py-1.5">{{ __('daily_arrears.total') }}</td><td class="{{ $n }}">{{ Money::signed($shown['before']) }}</td><td class="{{ $n }}">{{ Money::show($shown['due']) }}</td><td class="{{ $n }}">{{ Money::show($shown['in']) }}</td>
        @if ($let)<td class="{{ $n }}">{{ Money::show($shown['waived']) }}</td>@endif @if ($off)<td class="{{ $n }}">{{ Money::show($shown['written_off']) }}</td>@endif @if ($else)<td></td>@endif
        <td class="{{ $n }}">{{ Money::show($shown['next']) }}</td><td class="px-2 py-1.5 text-xs font-normal">@if ($shown['ahead'] > 0){{ __('daily_arrears.ahead_sum', ['amount' => Money::show($shown['ahead'])]) }}@endif</td>
    </tr></tfoot>
</table>
