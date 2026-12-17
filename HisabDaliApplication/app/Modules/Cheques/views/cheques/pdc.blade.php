{{--
    M13.15 Post-dated cheques (PDC): open cheques by date with filters (all open, dated this week, date
    passed and still open, dated later, bounced), received or issued, and the totals of each direction.
    Written by hand (batch 9; a list, not a CRUD page).
--}}
@php
    use App\Support\Display;
    use App\Modules\Ledger\Support\Money;
@endphp
<x-layouts.panel :title="__('cheques.pdc.title')">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
        <h1 class="text-xl font-semibold">{{ __('cheques.pdc.title') }}</h1>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('panel.cheques.index') }}" class="btn-secondary">{{ __('cheques.pdc.register') }}</a>
            @allowed('core.ledger.cheque.create')
            <a href="{{ route('panel.cheques.create', ['direction' => 'received']) }}" class="btn-primary">+ {{ __('cheques.add_received') }}</a>
            @endallowed
        </div>
    </div>

    <form method="GET" action="{{ route('panel.cheques.pdc') }}" class="flex flex-wrap gap-2 mb-4">
        <select name="filter" class="input max-w-xs" aria-label="{{ __('cheques.status_label') }}">
            @foreach (__('cheques.pdc.filters') as $key => $label)
                <option value="{{ $key }}" @selected($filter === $key)>{{ $label }}</option>
            @endforeach
        </select>
        <select name="direction" class="input max-w-xs" aria-label="{{ __('cheques.fields.direction') }}">
            <option value="">{{ __('cheques.all') }}</option>
            @foreach (__('cheques.direction_short') as $key => $label)
                <option value="{{ $key }}" @selected($direction === $key)>{{ $label }}</option>
            @endforeach
        </select>
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
    </form>

    @if ($filter === 'week')
        <p class="text-sm text-gray-600 mb-3">{{ __('cheques.pdc.week_range', ['from' => Display::date(\Illuminate\Support\Carbon::parse($today)), 'to' => Display::date(\Illuminate\Support\Carbon::parse($weekEnd))]) }}</p>
    @endif

    <div class="grid gap-4 sm:grid-cols-2 mb-4">
        <div class="card">
            <p class="text-sm text-gray-600">{{ __('cheques.pdc.total_received', ['n' => Display::number($totals['received']['n'])]) }}</p>
            <p class="text-2xl font-semibold text-emerald-700">{{ Money::show($totals['received']['paisa']) }}</p>
        </div>
        <div class="card">
            <p class="text-sm text-gray-600">{{ __('cheques.pdc.total_issued', ['n' => Display::number($totals['issued']['n'])]) }}</p>
            <p class="text-2xl font-semibold text-red-700">{{ Money::show($totals['issued']['paisa']) }}</p>
        </div>
    </div>

    @if ($cheques->isEmpty())
        <p class="card text-gray-600">{{ __('cheques.pdc.empty') }}</p>
    @else
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ __('cheques.fields.cheque_date') }}</th>
                        <th></th>
                        <th>{{ __('cheques.fields.direction') }}</th>
                        <th>{{ __('cheques.fields.party_id') }}</th>
                        <th>{{ __('cheques.fields.bank_name') }}</th>
                        <th>{{ __('cheques.fields.cheque_no') }}</th>
                        <th class="text-right">{{ __('cheques.fields.amount') }}</th>
                        <th>{{ __('cheques.status_label') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($cheques as $cheque)
                        @php $days = (int) \Illuminate\Support\Carbon::parse($today)->diffInDays($cheque->cheque_date, false); @endphp
                        <tr>
                            <td class="whitespace-nowrap"><a href="{{ route('panel.cheques.show', $cheque) }}" class="underline">{{ Display::date($cheque->cheque_date) }}</a></td>
                            <td class="whitespace-nowrap text-sm">
                                @if ($cheque->isOpen())
                                    @if ($days > 0){{ __('cheques.days_left', ['days' => Display::number($days)]) }}@elseif ($days === 0)<span class="font-medium">{{ __('cheques.today_word') }}</span>@else<span class="text-red-700">{{ __('cheques.days_over', ['days' => Display::number(-$days)]) }}</span>@endif
                                @endif
                            </td>
                            <td>{{ __('cheques.direction_short.'.$cheque->direction) }}</td>
                            <td>{{ $cheque->party?->name }}</td>
                            <td>{{ $cheque->bank_name }}</td>
                            <td>{{ Display::digits($cheque->cheque_no) }}</td>
                            <td class="text-right whitespace-nowrap">{{ Money::show((int) $cheque->amount_paisa) }}</td>
                            <td>@include('cheques::cheques._status', ['cheque' => $cheque])</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="mt-4">{{ $cheques->links() }}</div>
    @endif
</x-layouts.panel>
