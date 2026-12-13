{{--
    M13.02 Cashbook, day view (FR-M13.02-06, -07; BR-M13.02-03, -04). Written by
    hand (a read-only page): account picker with "সব টাকা", the date with arrows
    to the day before and after, opening, the day's lines, totals and closing;
    "no money moved" when the day is empty (MSG-M13.02-06).
--}}
@php
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;
    $day = \Carbon\Carbon::parse($date);
@endphp

<x-layouts.panel :title="__('cashbook.title')">
    <h1 class="text-xl sm:text-2xl font-semibold mb-1">{{ __('cashbook.title') }}</h1>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('cashbook.intro') }}</p>

    @include('cashbook::cashbook._filters', ['mode' => 'day'])

    <form method="GET" action="{{ route('panel.cashbook.index') }}" class="flex flex-wrap items-end gap-2 mb-4">
        <div class="flex-1 min-w-48">
            <label for="account" class="label">{{ __('cashbook.account') }}</label>
            <select id="account" name="account" class="input" onchange="this.form.submit()">
                <option value="all" @selected($account === 'all')>{{ __('cashbook.all_money') }}</option>
                @foreach ($options as $id => $label)
                    <option value="{{ $id }}" @selected($account === (string) $id)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="date" class="label">{{ __('cashbook.date') }}</label>
            <input type="date" id="date" name="date" value="{{ $date }}" max="{{ \App\Modules\Ledger\Support\LedgerReport::today() }}" class="input w-auto">
        </div>
        <button type="submit" class="btn-secondary">{{ __('cashbook.show') }}</button>
    </form>

    <div class="flex items-center justify-between gap-2 mb-3">
        <a href="{{ route('panel.cashbook.index', array_filter(['account' => $account === 'all' ? null : $account, 'date' => $previous])) }}" class="btn-secondary !px-3" aria-label="{{ __('cashbook.previous_day') }}">←</a>
        <p class="font-semibold text-center">{{ $accountName }} · {{ Display::date($day) }}</p>
        @if ($next)
            <a href="{{ route('panel.cashbook.index', array_filter(['account' => $account === 'all' ? null : $account, 'date' => $next])) }}" class="btn-secondary !px-3" aria-label="{{ __('cashbook.next_day') }}">→</a>
        @else
            <span class="btn-secondary !px-3 opacity-40" aria-hidden="true">→</span>
        @endif
    </div>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-4">
        <div class="card !p-3"><p class="text-xs text-gray-500">{{ __('cashbook.opening') }}</p><p @class(['font-semibold', 'text-rose-700' => $book['opening'] < 0])>{{ Money::signed($book['opening']) }}</p></div>
        <div class="card !p-3"><p class="text-xs text-gray-500">{{ __('cashbook.total_in') }}</p><p class="font-semibold text-emerald-700">{{ Money::show($book['in']) }}</p></div>
        <div class="card !p-3"><p class="text-xs text-gray-500">{{ __('cashbook.total_out') }}</p><p class="font-semibold text-rose-700">{{ Money::show($book['out']) }}</p></div>
        <div class="card !p-3"><p class="text-xs text-gray-500">{{ __('cashbook.closing') }}</p><p @class(['font-semibold', 'text-rose-700' => $book['closing'] < 0])>{{ Money::signed($book['closing']) }}</p></div>
    </div>

    <section class="card">
        @if ($book['lines'] === [])
            <p class="text-gray-600 text-center py-6">{{ __('cashbook.day_empty', ['date' => Display::date($day), 'account' => $accountName]) }}</p>
        @else
            @include('cashbook::cashbook._lines', ['lines' => $book['lines']])
        @endif
    </section>
</x-layouts.panel>
