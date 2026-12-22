{{-- M38.02 One driver's month: days, dues, deposits, what is owed; old money he hands in (/panel/daily_deposits/drivers/{driver}). Needs $driver, $month, $today, $first, $book (DayList::month), $now, $key, $accounts. Added by hand (batch 21). --}}
@php
    use App\Modules\DailyDeposits\Support\DayList; use App\Modules\DailyDeposits\Support\Roster; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; use Illuminate\Support\Carbon;
    $at = Carbon::parse($month.'-01');
    $go = fn (string $m) => route('panel.daily_deposits.driver', [$driver, 'month' => $m]);
@endphp
<x-layouts.panel :title="$driver->displayName().' · '.__('daily_deposits.driver_book')">
    <a href="{{ route('panel.daily_deposits.index') }}" class="btn-link !px-0">← {{ __('daily_deposits.title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ $driver->displayName() }}</h1>
    <p class="mb-3 mt-1 text-sm">{{ __('daily_deposits.now') }}: @include('daily_deposits::partials.owed', ['paisa' => $now])@if (Access::allows('transport.vehicle.driver.view') && Route::has('panel.drivers.show')) · <a href="{{ route('panel.drivers.show', $driver) }}" class="btn-link !px-0">{{ __('daily_deposits.driver_page') }}</a>@endif</p>

    <div class="card mb-3 flex flex-wrap items-center gap-2 !p-3">
        <a href="{{ $go($at->copy()->subMonth()->format('Y-m')) }}" class="btn-secondary" aria-label="{{ __('daily_deposits.month_before') }}">←</a>
        <span class="font-medium">{{ __('daily_deposits.months.'.$at->month) }} {{ Display::number($at->year) }}</span>
        @if ($month < substr($today, 0, 7))<a href="{{ $go($at->copy()->addMonth()->format('Y-m')) }}" class="btn-secondary" aria-label="{{ __('daily_deposits.month_after') }}">→</a>@endif
    </div>

    <dl class="mb-3 grid grid-cols-2 gap-2 text-sm sm:grid-cols-4">
        <div class="card !p-3"><dt class="text-gray-600">{{ __('daily_deposits.at_start') }}</dt><dd>@include('daily_deposits::partials.owed', ['paisa' => $book['start']])</dd></div>
        <div class="card !p-3"><dt class="text-gray-600">{{ __('daily_deposits.figures.due_month') }}</dt><dd class="font-semibold">{{ Money::show($book['due']) }}</dd></div>
        <div class="card !p-3"><dt class="text-gray-600">{{ __('daily_deposits.figures.in') }}</dt><dd class="font-semibold text-emerald-700">{{ Money::show($book['in']) }}</dd></div>
        <div class="card !p-3"><dt class="text-gray-600">{{ __('daily_deposits.at_end') }}</dt><dd>@include('daily_deposits::partials.owed', ['paisa' => $book['end']])</dd></div>
    </dl>

    @if (Access::allows('transport.collection.deposit.create'))
        <details class="card mb-3" @if ($errors->any()) open @endif>
            <summary class="cursor-pointer font-medium">{{ __('daily_deposits.old_money') }}</summary>
            <p class="help">{{ __('daily_deposits.old_money_help') }}</p>
            <form method="POST" action="{{ route('panel.daily_deposits.driver.store', $driver) }}" class="mt-3 grid gap-3 sm:grid-cols-4 sm:items-end" novalidate>
                @csrf
                <input type="hidden" name="key" value="{{ old('key') ?? $key }}">
                <x-form.number name="amount" :label="__('daily_deposits.fields.amount')" required />
                <x-form.select name="account_id" :label="__('daily_deposits.fields.account_id')" :options="$accounts" :value="array_key_first($accounts)" required />
                <x-form.date name="day" :label="__('daily_deposits.fields.day')" :value="$today" min="{{ $first }}" max="{{ $today }}" required />
                <div><button type="submit" class="btn-primary">{{ __('ui.save') }}</button></div>
            </form>
            @foreach (['deposit', 'key'] as $field) @error($field)<p class="error">{{ $message }}</p>@enderror @endforeach
        </details>
    @endif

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
                        @foreach ($row->deposits as $deposit)<p class="pl-3">@include('daily_deposits::partials.deposit_line')</p>@endforeach
                    @endforeach
                    @foreach ($d['other'] as $deposit)<p class="pl-3">{{ __('daily_deposits.old_money_line') }}: @include('daily_deposits::partials.deposit_line')</p>@endforeach
                    @if ($d['else'] !== 0)<p class="text-gray-500">{{ __('daily_deposits.else', ['amount' => Money::signed($d['else'])]) }}</p>@endif
                </li>
            @endforeach
        </ul>
    @endif
</x-layouts.panel>
