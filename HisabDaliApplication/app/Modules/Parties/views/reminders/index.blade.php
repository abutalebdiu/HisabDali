{{--
    M10.05 Dues reminders "বাকির SMS" (SRS R1 Part 7 §7.1). Written by hand.
    The in-app list of parties whose SMS did not go (BR-M10.05-01: no SMS
    balance, or the gateway failed), then the SMS tried lately.
--}}
@php
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;
@endphp

<x-layouts.panel :title="__('parties.reminder.title')">
    <a href="{{ route('panel.parties.index') }}" class="btn-link !px-0">← {{ __('parties.back') }}</a>
    <div class="flex flex-wrap items-start justify-between gap-3 mt-1 mb-1">
        <h1 class="text-xl sm:text-2xl font-semibold">{{ __('parties.reminder.title') }}</h1>
        <div class="flex gap-2">
            <a href="{{ route('panel.parties.reminder_create') }}" class="btn-primary">{{ __('parties.reminder.send_now') }}</a>
            @allowed('core.party.reminder.update')
                <a href="{{ route('panel.parties.reminder_settings') }}" class="btn-secondary">{{ __('parties.reminder_settings.title') }}</a>
            @endallowed
        </div>
    </div>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('parties.reminder.intro') }}</p>

    @unless ($smsReady)
        <p class="rounded-xl border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 mb-4">{{ __('parties.reminder.no_sms_module') }}</p>
    @endunless

    <section class="card mb-4" aria-labelledby="missed-title">
        <h2 id="missed-title" class="font-semibold">{{ __('parties.reminder.missed_title', ['count' => Display::number($missed->count())]) }}</h2>
        @if ($missed->isEmpty())
            <p class="text-sm text-gray-500 mt-2">{{ __('parties.reminder.missed_none') }}</p>
        @else
            <p class="text-sm text-amber-800 mt-1">{{ __('parties.reminder.no_balance') }}</p>
            <ul class="mt-3 divide-y divide-gray-100 text-sm">
                @foreach ($missed as $log)
                    <li class="py-2 flex items-start justify-between gap-3">
                        <span class="min-w-0">
                            <a href="{{ route('panel.parties.show', $log->party_id) }}" class="font-medium hover:underline">{{ $log->party?->name ?? '—' }}</a>
                            <span class="block text-xs text-gray-500">{{ __('parties.reminder.kinds.'.$log->kind) }} · {{ Display::date($log->created_at) }} · {{ __('parties.reminder.reasons.'.($log->reason ?? 'failed')) }}</span>
                        </span>
                        <span class="shrink-0 text-right">
                            <span class="block font-semibold text-emerald-700">{{ Money::show((int) $log->due_paisa) }}</span>
                            <a href="{{ route('panel.parties.reminder_create', ['party' => [$log->party_id]]) }}" class="btn-link !px-0 text-xs">{{ __('parties.reminder.try_again') }}</a>
                        </span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="card" aria-labelledby="recent-title">
        <h2 id="recent-title" class="font-semibold">{{ __('parties.reminder.recent_title') }}</h2>
        @if ($recent->isEmpty())
            <p class="text-sm text-gray-500 mt-2">{{ __('parties.reminder.recent_none') }}</p>
        @else
            <ul class="space-y-2 mt-3 sm:hidden text-sm">
                @foreach ($recent as $log)
                    <li class="rounded-xl border border-gray-100 p-3">
                        <span class="flex justify-between gap-2"><span class="font-medium">{{ $log->party?->name ?? '—' }}</span><span>{{ __('parties.reminder.statuses.'.$log->status) }}</span></span>
                        <span class="block text-xs text-gray-500">{{ __('parties.reminder.kinds.'.$log->kind) }} · {{ Display::date($log->created_at) }} · {{ Money::show((int) $log->due_paisa) }}</span>
                    </li>
                @endforeach
            </ul>
            <div class="overflow-x-auto hidden sm:block mt-3">
                <table class="table">
                    <thead>
                        <tr>
                            <th>{{ __('parties.col_date') }}</th>
                            <th>{{ __('parties.dues_age.party') }}</th>
                            <th>{{ __('parties.reminder.kind') }}</th>
                            <th class="text-right">{{ __('parties.dues_age.due') }}</th>
                            <th>{{ __('parties.reminder.status') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($recent as $log)
                            <tr>
                                <td class="whitespace-nowrap">{{ Display::date($log->created_at) }}</td>
                                <td>{{ $log->party?->name ?? '—' }}</td>
                                <td>{{ __('parties.reminder.kinds.'.$log->kind) }}</td>
                                <td class="text-right">{{ Money::show((int) $log->due_paisa) }}</td>
                                <td>{{ __('parties.reminder.statuses.'.$log->status) }}@if ($log->reason) <span class="block text-xs text-gray-500">{{ __('parties.reminder.reasons.'.$log->reason) }}</span>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</x-layouts.panel>
