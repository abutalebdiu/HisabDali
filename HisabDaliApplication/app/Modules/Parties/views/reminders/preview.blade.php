{{--
    M10.05 Send now, step 2: who gets the SMS, who is skipped and why, and
    the cost "{count} জনকে SMS যাবে, খরচ {segments}টি SMS" (MSG-M10.05-03).
    The cost goes back as cost_seen; if the server's count differs on send,
    this page comes back with MSG-M10.05-04. Without balance MSG-M10.05-02.
    Written by hand.
--}}
@php
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;
    $preview = $prepared['preview'];
    $ready = $prepared['ready'];
@endphp

<x-layouts.panel :title="__('parties.reminder.preview_title')">
    <a href="{{ route('panel.parties.reminder_create', ['party' => $partyIds]) }}" class="btn-link !px-0">← {{ __('parties.reminder.change_list') }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-1 mb-3">{{ __('parties.reminder.preview_title') }}</h1>

    @if ($changed)
        <p class="rounded-xl border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 mb-4" role="alert">{{ __('parties.reminder.cost_changed') }}</p>
    @endif

    <section class="card mb-4">
        <p class="text-lg font-semibold">{{ __('parties.reminder.preview', ['count' => Display::number($preview['count']), 'segments' => Display::number($preview['segments'])]) }}</p>
        @if ($preview['no_sms'])
            <p class="text-sm text-amber-800 mt-1">{{ __('parties.reminder.no_sms_module') }}</p>
        @else
            <p class="text-sm text-gray-600 mt-1">{{ __('parties.reminder.balance_now', ['balance' => Display::number($preview['balance'])]) }}</p>
            @unless ($preview['enough'])
                <p class="text-sm text-amber-800 mt-1">{{ __('parties.reminder.no_balance') }}</p>
            @endunless
        @endif
        @if ($ready !== [])
            <p class="text-xs text-gray-500 mt-3">{{ __('parties.reminder.sample') }}</p>
            <p class="mt-1 rounded-lg bg-gray-50 p-3 text-sm break-words">{{ $ready[0]['body'] }}</p>
            @if ($template === 'statement' && \App\Modules\Parties\Support\StatementLinks::on(\App\Support\Access\CurrentBusiness::get()))<p class="help">{{ __('statement_links.in_sms') }}</p>@endif
        @endif
    </section>

    @if ($ready !== [])
        <section class="card mb-4">
            <h2 class="font-semibold">{{ __('parties.reminder.will_get') }}</h2>
            <ul class="mt-2 divide-y divide-gray-100 text-sm">
                @foreach ($ready as $row)
                    <li class="py-2 flex justify-between gap-2"><span>{{ $row['party']->name }}</span><span class="font-medium">{{ Money::show($row['due']) }}</span></li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($prepared['skipped'] !== [])
        <section class="card mb-4">
            <h2 class="font-semibold">{{ __('parties.reminder.skipped') }}</h2>
            <ul class="mt-2 list-disc pl-5 text-sm text-gray-700 space-y-1">
                @foreach ($prepared['skipped'] as $row)
                    <li>{{ $row['reason'] }}</li>
                @endforeach
            </ul>
        </section>
    @endif

    <form method="POST" action="{{ route('panel.parties.reminder_send') }}" class="flex flex-wrap gap-2">
        @csrf
        @foreach ($partyIds as $id)
            <input type="hidden" name="party_ids[]" value="{{ $id }}">
        @endforeach
        <input type="hidden" name="template_key" value="{{ $template }}">
        <input type="hidden" name="cost_seen" value="{{ $preview['segments'] }}">
        <button class="btn-primary" @disabled($ready === [] || $preview['no_sms'])>{{ __('parties.reminder.send', ['count' => Display::number(count($ready))]) }}</button>
        <a href="{{ route('panel.parties.reminders') }}" class="btn-secondary">{{ __('ui.cancel') }}</a>
    </form>
</x-layouts.panel>
