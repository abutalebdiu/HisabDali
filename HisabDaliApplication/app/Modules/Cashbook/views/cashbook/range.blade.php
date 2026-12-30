{{--
    M13.02 Cashbook, range view (web PG-W17). Written by hand: one row per day
    with opening, in, out and closing, the day's lines on expand (details),
    at most 92 days, default this week from Saturday.
--}}
@php
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;
@endphp

<x-layouts.panel :title="__('cashbook.title')">
    <h1 class="text-xl sm:text-2xl font-semibold mb-1">{{ __('cashbook.title') }}</h1>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('cashbook.range_intro') }}</p>

    @include('cashbook::cashbook._filters', ['mode' => 'range'])

    <form method="GET" action="{{ route('panel.cashbook.index') }}" class="flex flex-wrap items-end gap-2 mb-4">
        <input type="hidden" name="view" value="range">
        <div class="flex-1 min-w-48">
            <label for="account" class="label">{{ __('cashbook.account') }}</label>
            <select id="account" name="account" class="input">
                <option value="all" @selected($account === 'all')>{{ __('cashbook.all_money') }}</option>
                @foreach ($options as $id => $label)
                    <option value="{{ $id }}" @selected($account === (string) $id)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="from" class="label">{{ __('cashbook.from') }}</label>
            <input type="date" id="from" name="from" value="{{ $from }}" max="{{ $to }}" class="input w-auto">
        </div>
        <div>
            <label for="to" class="label">{{ __('cashbook.to') }}</label>
            <input type="date" id="to" name="to" value="{{ $to }}" max="{{ \App\Modules\Ledger\Support\LedgerReport::today() }}" class="input w-auto">
        </div>
        <button type="submit" class="btn-secondary">{{ __('cashbook.show') }}</button>
    </form>

    @if ($rangeError)
        <p class="alert-error mb-4">{{ $rangeError }}</p>
    @endif

    <p class="font-semibold mb-2">{{ $accountName }} · {{ Display::date(\Carbon\Carbon::parse($from)) }} – {{ Display::date(\Carbon\Carbon::parse($to)) }}</p>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-4">
        <div class="card !p-3"><p class="text-xs text-gray-500">{{ __('cashbook.opening') }}</p><p @class(['font-semibold', 'text-rose-700' => $book['opening'] < 0])>{{ Money::signed($book['opening']) }}</p></div>
        <div class="card !p-3"><p class="text-xs text-gray-500">{{ __('cashbook.total_in') }}</p><p class="font-semibold text-emerald-700">{{ Money::show($book['in']) }}</p></div>
        <div class="card !p-3"><p class="text-xs text-gray-500">{{ __('cashbook.total_out') }}</p><p class="font-semibold text-rose-700">{{ Money::show($book['out']) }}</p></div>
        <div class="card !p-3"><p class="text-xs text-gray-500">{{ __('cashbook.closing') }}</p><p @class(['font-semibold', 'text-rose-700' => $book['closing'] < 0])>{{ Money::signed($book['closing']) }}</p></div>
    </div>

    <div class="space-y-2">
        @php \App\Modules\Vouchers\Support\VoucherAccess::know(collect($book['days'])->flatMap(fn (array $d) => array_column($d['lines'], 'voucher_id'))); @endphp
        @foreach (array_reverse($book['days']) as $day)
            @php $date = \Carbon\Carbon::parse($day['date']); @endphp
            <details class="card !p-0" @if ($day['lines'] === []) aria-disabled="true" @endif>
                <summary class="flex flex-wrap items-center justify-between gap-2 p-3 cursor-pointer">
                    <span class="font-medium">{{ Display::date($date) }}</span>
                    <span class="flex flex-wrap gap-x-4 gap-y-1 text-sm">
                        <span class="text-gray-500">{{ __('cashbook.opening') }} {{ Money::signed($day['opening']) }}</span>
                        <span class="text-emerald-700">+{{ Money::show($day['in']) }}</span>
                        <span class="text-rose-700">−{{ Money::show($day['out']) }}</span>
                        <span @class(['font-semibold', 'text-rose-700' => $day['closing'] < 0])>{{ Money::signed($day['closing']) }}</span>
                    </span>
                </summary>
                <div class="border-t px-3 pb-3">
                    @if ($day['lines'] === [])
                        <p class="text-sm text-gray-600 pt-3">{{ __('cashbook.day_empty', ['date' => Display::date($date), 'account' => $accountName]) }}</p>
                    @else
                        @include('cashbook::cashbook._lines', ['lines' => $day['lines']])
                    @endif
                </div>
            </details>
        @endforeach
    </div>
</x-layouts.panel>
