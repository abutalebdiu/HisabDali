{{-- M38.02 One driver's month: days, dues, deposits, what is owed; old money he hands in (/panel/daily_deposits/drivers/{driver}). Needs $driver, $month, $today, $first, $book (DayList::month), $now, $key, $accounts; of batch 22 $parts (Arrears), $kinds, $vehicles, $gone, $limits, $lets, $let, $blocked, $lateAsk. Added by hand (batch 21). --}}
@php
    use App\Modules\DailyDeposits\Support\Arrears; use App\Modules\DailyDeposits\Support\DayList; use App\Modules\DailyDeposits\Support\Roster; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; use Illuminate\Support\Carbon;
    $at = Carbon::parse($month.'-01');
    $go = fn (string $m) => route('panel.daily_deposits.driver', [$driver, 'month' => $m]);
@endphp
<x-layouts.panel :title="$driver->displayName().' · '.__('daily_deposits.driver_book')">
    <a href="{{ route('panel.daily_deposits.index') }}" class="btn-link !px-0">← {{ __('daily_deposits.title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ $driver->displayName() }}</h1>
    <p class="mb-3 mt-1 text-sm">{{ __('daily_deposits.now') }}: @include('daily_deposits::partials.owed', ['paisa' => $now])@if (Access::allows('transport.vehicle.driver.view') && Route::has('panel.drivers.show')) · <a href="{{ route('panel.drivers.show', $driver) }}" class="btn-link !px-0">{{ __('daily_deposits.driver_page') }}</a>@endif · @include('driver_ledger::partials.link')</p>

    <div class="card mb-3 flex flex-wrap items-center gap-2 !p-3">
        <a href="{{ $go($at->copy()->subMonth()->format('Y-m')) }}" class="btn-secondary" aria-label="{{ __('daily_deposits.month_before') }}">←</a>
        <span class="font-medium">{{ __('daily_deposits.months.'.$at->month) }} {{ Display::number($at->year) }}</span>
        @if ($month < substr($today, 0, 7))<a href="{{ $go($at->copy()->addMonth()->format('Y-m')) }}" class="btn-secondary" aria-label="{{ __('daily_deposits.month_after') }}">→</a>@endif
    </div>

    @if ($driver->isLeft() && $now > 0)<p class="card mb-3 text-sm text-amber-900">{{ __('daily_arrears.let.'.(in_array('write_off', $kinds, true) ? 'left' : 'left_owner'), ['amount' => Money::show($now)]) }}@if (in_array('write_off', $kinds, true)) <a href="#let-off" class="underline">{{ __('daily_arrears.kinds.write_off') }}</a>@endif</p>@endif
    @if ($gone > 0)<p class="card mb-3 text-sm text-violet-900">{{ __('daily_arrears.let.gone', ['amount' => Money::show($gone)]) }}</p>@endif
    @if ($parts !== [])
        <section class="card mb-3 !p-4 text-sm" aria-labelledby="parts-title">
            <h2 id="parts-title" class="font-semibold">{{ __('daily_arrears.by_day') }}</h2>
            <p class="text-gray-700">{{ Arrears::words($parts) }}</p>
            <ul class="mt-1 divide-y divide-gray-100">@foreach (array_slice($parts, 0, 62) as $part)<li class="flex justify-between gap-3 py-1"><span>{{ Display::date(Carbon::parse($part['day'])) }} <span class="text-xs text-gray-500">{{ $part['row'] === null ? __('daily_arrears.other_part') : ($vehicles[$part['asset']] ?? '') }}</span></span><span><span class="font-medium">{{ Money::show($part['left']) }}</span>@if ($part['left'] < $part['due']) <span class="text-xs text-gray-500">({{ __('daily_arrears.part_of', ['due' => Money::show($part['due'])]) }})</span>@endif</span></li>@endforeach</ul>
            <p class="help">{{ __('daily_arrears.by_day_help') }}</p>
        </section>
    @endif

    <dl class="mb-3 grid grid-cols-2 gap-2 text-sm sm:grid-cols-4">
        <div class="card !p-3"><dt class="text-gray-600">{{ __('daily_deposits.at_start') }}</dt><dd>@include('daily_deposits::partials.owed', ['paisa' => $book['start']])</dd></div>
        <div class="card !p-3"><dt class="text-gray-600">{{ __('daily_deposits.figures.due_month') }}</dt><dd class="font-semibold">{{ Money::show($book['due']) }}</dd></div>
        <div class="card !p-3"><dt class="text-gray-600">{{ __('daily_deposits.figures.in') }}</dt><dd class="font-semibold text-emerald-700">{{ Money::show($book['in']) }}</dd>@if ($book['let'] > 0)<dd class="text-xs text-violet-800">{{ __('daily_arrears.columns.waived') }}, {{ __('daily_arrears.columns.written_off') }}: {{ Money::show($book['let']) }}</dd>@endif</div>
        <div class="card !p-3"><dt class="text-gray-600">{{ __('daily_deposits.at_end') }}</dt><dd>@include('daily_deposits::partials.owed', ['paisa' => $book['end']])</dd></div>
    </dl>

    @if (Access::allows('transport.collection.deposit.create'))
        <details class="card mb-3" @if ($errors->hasAny(['amount', 'account_id', 'day', 'late_reason', 'deposit', 'key'])) open @endif>
            <summary class="cursor-pointer font-medium">{{ __('daily_deposits.old_money') }}</summary>
            <p class="help">{{ __('daily_deposits.old_money_help') }}</p>
            <form method="POST" action="{{ route('panel.daily_deposits.driver.store', $driver) }}" class="mt-3 grid gap-3 sm:grid-cols-4 sm:items-end" novalidate>
                @csrf
                <input type="hidden" name="key" value="{{ old('key') ?? $key }}">
                <x-form.number name="amount" :label="__('daily_deposits.fields.amount')" required />
                <x-form.select name="account_id" :label="__('daily_deposits.fields.account_id')" :options="$accounts" :value="array_key_first($accounts)" required />
                <x-form.date name="day" :label="__('daily_deposits.fields.day')" :value="$today" min="{{ $first }}" max="{{ $today }}" required />
                @if ($lateAsk)<div class="sm:col-span-3"><x-form.text name="late_reason" :label="__('daily_backdated.ask')" :help="__('daily_backdated.ask_help_form')" maxlength="200" /></div>@endif
                <div><button type="submit" class="btn-primary">{{ __('ui.save') }}</button></div>
            </form>
            @foreach (['deposit', 'key'] as $field) @error($field)<p class="error">{{ $message }}</p>@enderror @endforeach
        </details>
    @endif

    @includeWhen($kinds !== [] && $now > 0, 'daily_deposits::drivers._let_off')
    @includeWhen($lets->isNotEmpty(), 'daily_deposits::drivers._let_offs')

    @if ($book['days'] === [])<p class="card text-gray-600">{{ __('daily_deposits.nothing_this_month') }}</p>
    @else
        <ul class="card divide-y divide-gray-100 p-0 text-sm">
            @foreach ($book['days'] as $d)
                <li class="px-3 py-2.5 sm:px-4">
                    <div class="flex flex-wrap items-baseline justify-between gap-x-3">
                        <a href="{{ route('panel.daily_deposits.index', ['day' => $d['day']]) }}" class="font-medium hover:underline">{{ Display::date(Carbon::parse($d['day'])) }}</a>
                        <span class="text-xs">@include('daily_deposits::partials.owed', ['paisa' => $d['balance']])</span>
                    </div>
                    @foreach ($d['rows'] as $row)
                        <p class="text-gray-700">{{ Roster::label($row->asset) }}@if ($row->shift !== 'full') · {{ __('daily_deposits.shifts.'.$row->shift) }}@endif:
                            @if ($row->stood()){{ __('daily_deposits.did_not_run') }} ({{ __('daily_deposits.stood_reasons.'.$row->reason) }})@elseif ($row->due() > 0){{ __('daily_deposits.due') }} {{ Money::show($row->due()) }}@else{{ DayList::targetText($row->mode, $row->target_paisa) }}@endif</p>
                        @if ($row->late_days > 0)<p class="pl-3">{{ __('daily_backdated.day_changed') }}: @include('daily_deposits::partials.late', ['days' => $row->late_days, 'at' => $row->hand_at, 'name' => $row->changer?->name, 'reason' => $row->late_reason])</p>@endif
                        @foreach ($row->deposits as $deposit)<p class="pl-3">@include('daily_deposits::partials.deposit_line')</p>@endforeach
                    @endforeach
                    @foreach ($d['other'] as $deposit)<p class="pl-3">{{ __('daily_deposits.old_money_line') }}: @include('daily_deposits::partials.deposit_line')</p>@endforeach
                    @foreach ($d['lets'] as $line)<p class="pl-3">@include('daily_deposits::partials.let_line', ['ofDay' => true])</p>@endforeach
                    @if ($d['else'] !== 0)<p class="text-gray-500">{{ __('daily_deposits.else', ['amount' => Money::signed($d['else'])]) }}</p>@endif
                </li>
            @endforeach
        </ul>
    @endif
</x-layouts.panel>
