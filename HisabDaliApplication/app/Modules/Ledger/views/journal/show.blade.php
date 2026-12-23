{{--
    M13.01 One journal entry: date, details, who posted it and when, every
    line with its account, debit and credit, the totals, and the link to the
    entry it reverses or that reversed it. The owner may reverse a manual
    entry with a reason (FR-M13.11-13). Nothing here edits or deletes.
--}}
@php
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;
@endphp

<x-layouts.panel :title="__('ledger.journal.title')">
    <a href="{{ route('panel.journal.index') }}" class="btn-link !px-0 text-sm">← {{ __('ledger.journal.title') }}</a>

    <div class="flex flex-wrap items-start justify-between gap-3 mt-1 mb-4">
        <div class="min-w-0">
            <h1 class="text-xl sm:text-2xl font-semibold">{{ $entry->description ?: __('ledger.journal.kinds.'.$entry->entry_kind) }}</h1>
            <p class="text-sm text-gray-600">
                {{ Display::date($entry->entry_date) }} · {{ __('ledger.journal.kinds.'.$entry->entry_kind) }} ·
                {{ $entry->isManual() ? __('ledger.journal.sources.manual_journal') : __('ledger.journal.sources.other') }}
            </p>
        </div>
        <p class="text-xl font-semibold text-gray-900">{{ $entry->totalText() }}</p>
    </div>

    <dl class="card grid gap-3 sm:grid-cols-3 text-sm mb-4">
        <div><dt class="text-xs text-gray-500">{{ __('ledger.journal.posted_by') }}</dt><dd>{{ $entry->poster?->name ?? '—' }}</dd></div>
        <div><dt class="text-xs text-gray-500">{{ __('ledger.journal.posted_at') }}</dt><dd>{{ $entry->posted_at ? Display::date($entry->posted_at).' '.Display::digits($entry->posted_at->timezone('Asia/Dhaka')->format('H:i')) : '—' }}</dd></div>
        <div><dt class="text-xs text-gray-500">{{ __('ledger.journal.rule') }}</dt><dd class="font-mono text-xs">{{ $entry->posting_rule }}</dd></div>
        @if ($entry->posted_late)
            <div class="sm:col-span-3 text-amber-800">{{ __('ledger.journal.posted_late') }}</div>
        @endif
        @if ($entry->isReversal())
            <div class="sm:col-span-3">
                <dt class="text-xs text-gray-500">{{ __('ledger.journal.reason') }}</dt><dd>{{ $entry->reason }}</dd>
                @if ($entry->reverses)
                    <dd class="mt-1">{{ __('ledger.journal.reverses') }}: <a href="{{ route('panel.journal.show', $entry->reverses) }}" class="btn-link !px-0">{{ __('ledger.journal.open_entry') }}</a></dd>
                @endif
            </div>
        @endif
        @if ($entry->reversal)
            <div class="sm:col-span-3">{{ __('ledger.journal.reversed_by') }}: <a href="{{ route('panel.journal.show', $entry->reversal) }}" class="btn-link !px-0">{{ __('ledger.journal.open_entry') }}</a></div>
        @endif
    </dl>

    <section class="card p-0 overflow-x-auto" aria-label="{{ __('ledger.journal.lines') }}">
        {{-- Phone: one row per line --}}
        <ul class="divide-y divide-gray-100 sm:hidden">
            @foreach ($entry->lines as $line)
                <li class="p-4 flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-sm font-medium text-gray-900">{{ $line->account?->label() }}</p>
                        <p class="text-xs text-gray-500"><span class="font-mono">{{ Display::digits((string) $line->account?->code) }}</span>@if ($line->party) · {{ $line->party->name }}@endif @if ($line->description) · {{ $line->description }}@endif</p>
                    </div>
                    <p class="shrink-0 text-sm text-right">
                        @if ($line->debit > 0)<span class="text-xs text-gray-500">{{ __('ledger.journal.debit') }}</span> {{ Money::show($line->debit) }}@else<span class="text-xs text-gray-500">{{ __('ledger.journal.credit') }}</span> {{ Money::show($line->credit) }}@endif
                    </p>
                </li>
            @endforeach
        </ul>

        {{-- Wider screens: table --}}
        <table class="table hidden sm:table">
            <thead>
                <tr>
                    <th>{{ __('ledger.journal.account') }}</th>
                    <th>{{ __('ledger.journal.dimensions') }}</th>
                    <th class="text-right">{{ __('ledger.journal.debit') }}</th>
                    <th class="text-right">{{ __('ledger.journal.credit') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($entry->lines as $line)
                    <tr>
                        <td>
                            <a href="{{ route('panel.accounts.show', $line->account_id) }}" class="btn-link !px-0"><span class="font-mono">{{ Display::digits((string) $line->account?->code) }}</span> {{ $line->account?->label() }}</a>
                            @if ($line->description)<span class="block text-xs text-gray-500">{{ $line->description }}</span>@endif
                        </td>
                        <td class="text-gray-600">{{ $line->party?->name }}</td>
                        <td class="text-right whitespace-nowrap">{{ $line->debit > 0 ? Money::show($line->debit) : '' }}</td>
                        <td class="text-right whitespace-nowrap">{{ $line->credit > 0 ? Money::show($line->credit) : '' }}</td>
                    </tr>
                @endforeach
            </tbody>
            @unless ($hidden)<tfoot>
                <tr class="font-semibold">
                    <td colspan="2">{{ __('ledger.journal.totals') }}</td>
                    <td class="text-right whitespace-nowrap">{{ Money::show((int) $entry->lines->sum('debit')) }}</td>
                    <td class="text-right whitespace-nowrap">{{ Money::show((int) $entry->lines->sum('credit')) }}</td>
                </tr>
            </tfoot>@endunless
        </table>
    </section>
    @if ($hidden)<p class="mt-2 text-sm text-gray-600">{{ __('ledger.ticket_hidden.entry') }}</p>@endif

    @if ($canReverse)
        @allowed('core.ledger.owner_money.create')
        <form method="POST" action="{{ route('panel.journal.reverse', $entry) }}" class="card mt-4" novalidate>
            @csrf
            <h2 class="font-semibold mb-1">{{ __('ledger.journal.reverse') }}</h2>
            <p class="text-sm text-gray-600 mb-3">{{ __('ledger.journal.reverse_help') }}</p>
            <x-form.text name="reason" :label="__('ledger.fields.reason')" :help="__('ledger.help.reason')" required maxlength="250" />
            <button type="submit" class="btn-secondary mt-3">{{ __('ledger.journal.reverse') }}</button>
        </form>
        @endallowed
    @elseif ($entry->isOriginal() && ! $entry->isManual() && ! $entry->reversal)
        <p class="text-xs text-gray-500 mt-3">{{ __('ledger.journal.reverse_only_manual') }}</p>
    @endif
</x-layouts.panel>
