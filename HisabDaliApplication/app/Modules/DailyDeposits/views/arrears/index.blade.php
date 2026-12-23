{{--
    M38.03 What every driver owes and what goes on to the next day
    (/panel/daily_arrears?day=…&show=owes|nothing&q=…). Cards on a phone, a
    table on a wide screen and on paper (print=1). Needs $day, $today, $show,
    $words, $rows, $sums (everybody), $shown (what the filter leaves), $failed.
    Added by hand (batch 22).
--}}
@php
    use App\Modules\DailyDeposits\Support\Arrears; use App\Modules\Ledger\Support\Money; use App\Support\Display; use Illuminate\Support\Carbon;
    $date = Carbon::parse($day);
    $go = fn (array $q) => route('panel.daily_arrears.index', array_filter($q + ['day' => $day === $today ? null : $day, 'show' => $show, 'q' => $words]));
@endphp
<x-layouts.panel :title="__('daily_arrears.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('daily_arrears.title') }}</h1>
    <p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('daily_arrears.intro') }}</p>
    @include('daily_deposits::partials.nav', ['at' => 'arrears'])

    <form method="GET" action="{{ route('panel.daily_arrears.index') }}" class="card mb-3 flex flex-wrap items-end gap-2 !p-3">
        @if ($show)<input type="hidden" name="show" value="{{ $show }}">@endif
        <a href="{{ $go(['day' => $date->copy()->subDay()->toDateString()]) }}" class="btn-secondary" aria-label="{{ __('daily_deposits.day_before') }}">←</a>
        <div class="min-w-0 flex-1 sm:flex-none"><label for="arrears_day" class="label">{{ __('daily_deposits.week.'.strtolower($date->format('D'))) }}@if ($day === $today), {{ __('daily_deposits.today') }}@endif</label><input type="date" id="arrears_day" name="day" value="{{ $day }}" max="{{ $today }}" class="input"></div>
        @if ($day < $today)<a href="{{ $go(['day' => $date->copy()->addDay()->toDateString()]) }}" class="btn-secondary" aria-label="{{ __('daily_deposits.day_after') }}">→</a>@endif
        <div class="basis-full sm:basis-auto"><label for="arrears_q" class="label">{{ __('daily_arrears.search') }}</label><input type="search" id="arrears_q" name="q" value="{{ $words }}" maxlength="60" class="input"></div>
        <button type="submit" class="btn-secondary">{{ __('daily_deposits.open') }}</button>
        <a href="{{ $go(['print' => 1]) }}" class="btn-link" target="_blank" rel="noopener">{{ __('daily_arrears.print') }}</a>
    </form>
    @if ($failed > 0)<p class="card error mb-3 !mt-0" role="alert">{{ __('daily_deposits.day_failed', ['count' => Display::number($failed)]) }}</p>@endif

    <dl class="mb-3 grid grid-cols-2 gap-2 text-sm sm:grid-cols-4">
        <div class="card !p-3"><dt class="text-gray-600">{{ __('daily_arrears.columns.due') }}</dt><dd class="text-base font-semibold sm:text-xl">{{ Money::show($sums['due']) }}</dd></div>
        <div class="card !p-3"><dt class="text-gray-600">{{ __('daily_arrears.columns.in') }}</dt><dd class="text-base font-semibold text-emerald-700 sm:text-xl">{{ Money::show($sums['in']) }}</dd></div>
        <div class="card !p-3"><dt class="text-gray-600">{{ __('daily_arrears.columns.waived') }}@if ($sums['written_off'] > 0), {{ __('daily_arrears.columns.written_off') }}@endif</dt><dd class="text-base font-semibold sm:text-xl">{{ Money::show($sums['waived'] + $sums['written_off']) }}</dd></div>
        <div class="card !p-3"><dt class="text-gray-600">{{ __('daily_arrears.columns.next') }}</dt><dd class="text-base font-semibold text-rose-700 sm:text-xl">{{ Money::show($sums['next']) }}</dd>@if ($sums['ahead'] > 0)<dd class="text-xs text-gray-500">{{ __('daily_arrears.ahead_sum', ['amount' => Money::show($sums['ahead'])]) }}</dd>@endif</div>
    </dl>
    @if ($sums['nothing'] + $sums['part'] > 0)<p class="mb-3 text-sm text-gray-700">{{ __('daily_arrears.counts', ['nothing' => Display::number($sums['nothing']), 'part' => Display::number($sums['part'])]) }}</p>@endif

    <nav class="mb-3 flex flex-wrap gap-2 text-sm" aria-label="{{ __('daily_arrears.columns.state') }}">
        @foreach (['all' => null, 'owes' => 'owes', 'nothing' => 'nothing'] as $key => $value)
            <a href="{{ route('panel.daily_arrears.index', array_filter(['day' => $day === $today ? null : $day, 'show' => $value, 'q' => $words])) }}" @if ($show === $value) aria-current="page" @endif @class(['rounded-lg border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $show === $value, 'border-gray-200 bg-white text-gray-700' => $show !== $value])>{{ __('daily_arrears.filters.'.$key) }}</a>
        @endforeach
    </nav>

    @if ($rows === [])<p class="card text-gray-600">{{ __($sums['drivers'] === 0 ? 'daily_arrears.nobody' : 'daily_arrears.nobody_so') }}</p>
    @else
        <ul class="card divide-y divide-gray-100 p-0 text-sm lg:hidden">
            @foreach ($rows as $r)
                <li class="px-3 py-3">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">@if ($r['driver'])<a href="{{ route('panel.daily_deposits.driver', $r['driver']) }}" class="font-medium hover:underline">{{ $r['name'] }}</a>@else<span class="font-medium">{{ $r['name'] }}</span>@endif
                            <p class="text-xs text-gray-600">{{ implode(', ', $r['vehicles']) }}@if ($r['left']) {{ __('daily_arrears.left_job') }}@endif</p>@include('daily_deposits::arrears._state')</div>
                        <div class="shrink-0 text-right"><p class="text-xs text-gray-500">{{ __('daily_arrears.columns.next') }}</p>@include('daily_deposits::arrears._next')</div>
                    </div>
                    <p class="mt-1 text-xs text-gray-600">{{ __('daily_arrears.columns.before') }} {{ Money::signed($r['before']) }} · {{ __('daily_arrears.columns.due') }} {{ Money::show($r['due']) }} · {{ __('daily_arrears.columns.in') }} {{ Money::show($r['in'] + $r['income']) }}@foreach (['waived', 'written_off'] as $k)@if ($r[$k] > 0) · {{ __('daily_arrears.columns.'.$k) }} {{ Money::show($r[$k]) }}@endif @endforeach @if ($r['else'] !== 0) · {{ __('daily_arrears.columns.else') }} {{ Money::signed($r['else']) }}@endif</p>
                    @if ($r['parts'] !== [])<p class="text-xs text-gray-700">{{ Arrears::words($r['parts']) }}</p>@endif
                </li>
            @endforeach
        </ul>
        <div class="card hidden overflow-x-auto p-0 text-sm lg:block">@include('daily_deposits::arrears._table', ['links' => true])</div>
    @endif
</x-layouts.panel>
