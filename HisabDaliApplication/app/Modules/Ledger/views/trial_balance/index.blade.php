{{--
    M13.01 Trial balance (রেওয়ামিল, FR-M13.01-06): every account with a
    non-zero balance on the chosen date, its debit or credit balance, the
    two totals and a balanced / not balanced marker (MSG-M13.01-06 / 07).
    One card per account on a phone, a table on wider screens.
--}}
@php
    use App\Modules\Ledger\Support\LedgerReport;
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;
@endphp

<x-layouts.panel :title="__('ledger.trial.title')">
    <a href="{{ route('panel.accounts.index') }}" class="btn-link !px-0 text-sm">← {{ __('ledger.back') }}</a>
    <div class="flex flex-wrap items-start justify-between gap-3 mt-1 mb-1">
        <h1 class="text-xl sm:text-2xl font-semibold">{{ __('ledger.trial.title') }}</h1>
        <form method="GET" action="{{ route('panel.trial_balance.index') }}" class="flex items-end gap-2">
            <div>
                <label for="as_of" class="label">{{ __('ledger.trial.as_of') }}</label>
                <input type="date" id="as_of" name="as_of" value="{{ $asOf }}" max="{{ LedgerReport::today() }}" class="input w-auto">
            </div>
            <button type="submit" class="btn-secondary">{{ __('ledger.trial.show_button') }}</button>
        </form>
    </div>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('ledger.trial.intro') }}</p>

    @if ($trial['rows'] === [])
        <p class="card text-gray-600">{{ __('ledger.trial.empty') }}</p>
    @else
        @if ($trial['balanced'])
            <p class="alert-success" role="status">✓ {{ __('ledger.trial.balanced', ['amount' => Money::show($trial['total_debit'])]) }}</p>
        @else
            <p class="alert-error" role="alert">{{ __('ledger.trial.unbalanced') }}</p>
        @endif

        {{-- Phone: one card per account --}}
        <div class="space-y-2 sm:hidden">
            @foreach ($trial['rows'] as $row)
                <a href="{{ route('panel.accounts.show', $row['account']) }}" class="card !p-4 flex items-start justify-between gap-3">
                    <span class="min-w-0">
                        <span class="block font-medium text-gray-900">{{ $row['account']->label() }}</span>
                        <span class="block text-xs text-gray-500 font-mono">{{ Display::digits($row['account']->code) }}</span>
                    </span>
                    <span class="shrink-0 text-right text-sm">
                        <span class="block text-xs text-gray-500">{{ $row['debit'] > 0 ? __('ledger.trial.debit') : __('ledger.trial.credit') }}</span>
                        <span class="font-semibold">{{ Money::show($row['debit'] > 0 ? $row['debit'] : $row['credit']) }}</span>
                    </span>
                </a>
            @endforeach
            <div class="card !p-4 flex justify-between text-sm font-semibold">
                <span>{{ __('ledger.trial.total') }}</span>
                <span class="text-right">{{ __('ledger.trial.debit') }} {{ Money::show($trial['total_debit']) }}<br>{{ __('ledger.trial.credit') }} {{ Money::show($trial['total_credit']) }}</span>
            </div>
        </div>

        {{-- Wider screens: table --}}
        <div class="card overflow-x-auto p-0 hidden sm:block">
            <table class="table">
                <thead>
                    <tr>
                        <th class="w-20">{{ __('ledger.trial.code') }}</th>
                        <th>{{ __('ledger.trial.account') }}</th>
                        <th class="text-right">{{ __('ledger.trial.debit') }}</th>
                        <th class="text-right">{{ __('ledger.trial.credit') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($trial['rows'] as $row)
                        <tr>
                            <td class="font-mono text-gray-600">{{ Display::digits($row['account']->code) }}</td>
                            <td><a href="{{ route('panel.accounts.show', $row['account']) }}" class="btn-link !px-0">{{ $row['account']->label() }}</a></td>
                            <td class="text-right whitespace-nowrap">{{ $row['debit'] > 0 ? Money::show($row['debit']) : '' }}</td>
                            <td class="text-right whitespace-nowrap">{{ $row['credit'] > 0 ? Money::show($row['credit']) : '' }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr class="font-semibold">
                        <td colspan="2">
                            {{ __('ledger.trial.total') }}
                            <span @class(['ml-2 rounded-full px-2 py-0.5 text-xs', 'bg-emerald-50 text-emerald-700' => $trial['balanced'], 'bg-rose-50 text-rose-700' => ! $trial['balanced']])>{{ $trial['balanced'] ? __('ledger.trial.badge_ok') : __('ledger.trial.badge_bad') }}</span>
                        </td>
                        <td class="text-right whitespace-nowrap">{{ Money::show($trial['total_debit']) }}</td>
                        <td class="text-right whitespace-nowrap">{{ Money::show($trial['total_credit']) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    @endif
</x-layouts.panel>
