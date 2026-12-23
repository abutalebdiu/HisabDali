{{--
    M13.01 Journal: every posted entry, newest first, with a date range,
    all / manual / reversal chips and search by details. One card per entry
    on a phone, a table on wider screens. Read only; the owner also sees
    "Manual entry".
--}}
@php
    use App\Models\JournalEntry;
    use App\Modules\Ledger\Support\LedgerReport;
    use App\Support\Display;
    $keep = fn (array $change) => route('panel.journal.index', array_filter(array_replace(['show' => $filter === 'all' ? null : $filter, 'q' => $search ?: null, 'from' => $from, 'to' => $to], $change)));
    $source = fn (JournalEntry $e) => $e->isManual() ? __('ledger.journal.sources.manual_journal') : __('ledger.journal.sources.other');
@endphp

<x-layouts.panel :title="__('ledger.journal.title')">
    <a href="{{ route('panel.accounts.index') }}" class="btn-link !px-0 text-sm">← {{ __('ledger.back') }}</a>
    <div class="flex flex-wrap items-start justify-between gap-3 mt-1 mb-1">
        <h1 class="text-xl sm:text-2xl font-semibold">{{ __('ledger.journal.title') }}</h1>
        @if ($canManual)
            @allowed('core.ledger.owner_money.create')
            <a href="{{ route('panel.journal.create') }}" class="btn-primary">@include('site.partials.icon', ['name' => 'plus', 'class' => 'h-4 w-4']) {{ __('ledger.journal.new') }}</a>
            @endallowed
        @endif
    </div>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('ledger.journal.intro') }}</p>

    <div class="flex flex-wrap items-center gap-2 mb-4">
        @foreach (['all', 'manual', 'reversal'] as $chip)
            <a href="{{ $keep(['show' => $chip === 'all' ? null : $chip]) }}"
               @class(['whitespace-nowrap rounded-full px-3 py-1.5 text-sm ring-1 ring-inset', 'bg-emerald-600 text-white ring-emerald-600' => $filter === $chip, 'bg-white text-gray-700 ring-gray-200 hover:bg-gray-50' => $filter !== $chip])>
                {{ __('ledger.journal.filters.'.$chip) }}
            </a>
        @endforeach
        <form method="GET" action="{{ route('panel.journal.index') }}" class="flex flex-wrap gap-2 w-full sm:w-auto sm:ml-auto" role="search">
            @if ($filter !== 'all')<input type="hidden" name="show" value="{{ $filter }}">@endif
            <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('ledger.journal.search_placeholder') }}" class="input flex-1 sm:w-48" aria-label="{{ __('ui.search') }}">
            <input type="date" name="from" value="{{ $from }}" max="{{ LedgerReport::today() }}" class="input w-auto" aria-label="{{ __('ledger.journal.from') }}" title="{{ __('ledger.journal.from') }}">
            <input type="date" name="to" value="{{ $to }}" max="{{ LedgerReport::today() }}" class="input w-auto" aria-label="{{ __('ledger.journal.to') }}" title="{{ __('ledger.journal.to') }}">
            <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        </form>
    </div>

    @if ($entries->isEmpty())
        <p class="card text-gray-600">{{ $search === '' && $filter === 'all' ? __('ledger.journal.empty') : __('ui.no_match') }}</p>
    @else
        {{-- Phone: one card per entry --}}
        <div class="space-y-2 sm:hidden">
            @foreach ($entries as $entry)
                <a href="{{ route('panel.journal.show', $entry) }}" class="card !p-4 block">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="text-xs text-gray-500">{{ Display::date($entry->entry_date) }} · {{ $source($entry) }}</p>
                            <p class="font-medium text-gray-900">{{ $entry->description ?: __('ledger.journal.kinds.'.$entry->entry_kind) }}</p>
                            <div class="mt-1 flex flex-wrap gap-1">
                                @if ($entry->isReversal())<span class="rounded-full bg-amber-50 px-2 py-0.5 text-xs text-amber-800">{{ __('ledger.journal.kinds.reversal') }}</span>@endif
                                @if ($entry->reversal)<span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-600">{{ __('ledger.journal.reversed_by') }}</span>@endif
                            </div>
                        </div>
                        <span class="shrink-0 text-sm font-semibold text-gray-900">{{ $entry->totalText() }}</span>
                    </div>
                </a>
            @endforeach
        </div>

        {{-- Wider screens: table --}}
        <div class="card overflow-x-auto p-0 hidden sm:block">
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ __('ledger.journal.date') }}</th>
                        <th>{{ __('ledger.journal.what') }}</th>
                        <th>{{ __('ledger.journal.source') }}</th>
                        <th class="text-right">{{ __('ledger.journal.lines') }}</th>
                        <th class="text-right">{{ __('ledger.journal.total') }}</th>
                        <th class="text-right"><span class="sr-only">{{ __('ui.actions') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($entries as $entry)
                        <tr>
                            <td class="whitespace-nowrap">{{ Display::date($entry->entry_date) }}</td>
                            <td>
                                <span class="text-gray-900">{{ $entry->description ?: __('ledger.journal.kinds.'.$entry->entry_kind) }}</span>
                                @if ($entry->isReversal())<span class="ml-1 rounded-full bg-amber-50 px-2 py-0.5 text-xs text-amber-800">{{ __('ledger.journal.kinds.reversal') }}</span>@endif
                                @if ($entry->reversal)<span class="ml-1 rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-600">{{ __('ledger.journal.reversed_by') }}</span>@endif
                            </td>
                            <td class="text-gray-600">{{ $source($entry) }}</td>
                            <td class="text-right">{{ \App\Modules\AirTickets\Support\TicketVeil::hides($entry->posting_rule) ? '—' : Display::number($entry->lines_count) }}</td>
                            <td class="text-right whitespace-nowrap font-medium">{{ $entry->totalText() }}</td>
                            <td class="text-right"><a href="{{ route('panel.journal.show', $entry) }}" class="btn-link">{{ __('ui.view') }}</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="mt-4">{{ $entries->links() }}</div>
    @endif
</x-layouts.panel>
