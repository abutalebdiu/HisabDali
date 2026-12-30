{{--
    M10.01 Party detail: balance, roles, contact, the earlier balance,
    and the actions edit, archive/restore and delete (Owner).
    The full ledger PG-A38 is M10.02 (next); BN-09 explains the balance.
    Batch 5 (hand-edited): each role chip can be closed and opened again
    (M10.04; grey when its module is off, MSG-M10.04-06); "বাকির সীমা" with
    the due on 1100, its age and the late mark (M10.06); SMS choices, the
    last SMS and "রিমাইন্ডার পাঠান" (M10.05).
--}}
@php
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;
    $balance = $party->balance();
@endphp

<x-layouts.panel :title="$party->name">
    <a href="{{ route('panel.parties.index') }}" class="btn-link !px-0">← {{ __('parties.back') }}</a>

    <div class="grid gap-4 lg:grid-cols-3 mt-2">
        <div class="lg:col-span-2 space-y-4">
            <section class="card">
                <div class="flex items-start gap-4">
                    <span class="h-14 w-14 shrink-0 rounded-2xl bg-emerald-100 text-emerald-800 grid place-items-center text-xl font-semibold">{{ mb_substr($party->name, 0, 1) }}</span>
                    <div class="min-w-0 flex-1">
                        <h1 class="text-xl sm:text-2xl font-semibold">{{ $party->name }}</h1>
                        @if ($party->trade_name)<p class="text-sm text-gray-600">{{ $party->trade_name }}</p>@endif
                        <div class="mt-1.5 flex flex-wrap gap-1">
                            @foreach (array_diff($party->roleKeys(), $hidden) as $key)
                                @php $off = in_array($key, $moduleOff, true); @endphp
                                <span @class(['inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs', 'bg-indigo-50 text-indigo-700' => ! $off, 'bg-gray-100 text-gray-500' => $off])
                                      @if ($off) title="{{ __('parties.role.module_off', ['role' => __('parties.roles.'.$key)]) }}" @endif>
                                    {{ __('parties.roles.'.$key) }}
                                    @allowed('core.party.party.update')
                                        @unless ($party->isArchived())
                                            <form method="POST" action="{{ route('panel.parties.role_close', [$party, $key]) }}" class="inline"
                                                  onsubmit="return confirm(@js(__('parties.role.close_confirm', ['name' => $party->name, 'role' => __('parties.roles.'.$key)])))">
                                                @csrf<button class="leading-none text-gray-400 hover:text-red-700" aria-label="{{ __('parties.role.close', ['role' => __('parties.roles.'.$key)]) }}">×</button>
                                            </form>
                                        @endunless
                                    @endallowed
                                </span>
                            @endforeach
                            @foreach (array_diff($party->closedRoleKeys(), $hidden) as $key)
                                <span class="inline-flex items-center gap-1 rounded-full bg-gray-100 text-gray-400 px-2 py-0.5 text-xs" title="{{ __('parties.role.closed') }}">
                                    <span class="line-through">{{ __('parties.roles.'.$key) }}</span>
                                    @allowed('core.party.party.update')
                                        <form method="POST" action="{{ route('panel.parties.role_open', [$party, $key]) }}" class="inline">
                                            @csrf<button class="text-emerald-700 hover:underline">{{ __('parties.role.reopen') }}</button>
                                        </form>
                                    @endallowed
                                </span>
                            @endforeach
                            @if ($party->isArchived())
                                <span class="rounded-full bg-gray-200 text-gray-700 px-2 py-0.5 text-xs">{{ __('parties.filters.archived') }}</span>
                            @endif
                        </div>
                        @if ($moduleOff !== [])
                            <p class="help">{{ __('parties.role.module_off', ['role' => implode(', ', array_map(fn ($k) => __('parties.roles.'.$k), $moduleOff))]) }}</p>
                        @endif
                    </div>
                </div>

                <div @class(['mt-4 rounded-2xl p-4 text-center', 'bg-emerald-50' => $balance > 0, 'bg-rose-50' => $balance < 0, 'bg-gray-50' => $balance == 0])>
                    <p class="text-sm text-gray-600">{{ $balance > 0 ? __('parties.balance_receive') : ($balance < 0 ? __('parties.balance_pay') : __('parties.balance_none')) }}</p>
                    <p @class(['text-3xl font-bold mt-1', 'text-emerald-700' => $balance > 0, 'text-rose-700' => $balance < 0, 'text-gray-500' => $balance == 0])>{{ Display::money($balance) }}</p>
                    <p class="text-xs text-gray-500 mt-1">{{ __('parties.balance_sample') }}</p>
                </div>

                <div class="mt-4 grid grid-cols-2 sm:grid-cols-4 gap-2 text-sm">
                    @foreach (['sale' => 'cash', 'collect' => 'check', 'purchase' => 'bag', 'pay' => 'minus'] as $act => $icon)
                        <span class="rounded-xl border border-dashed border-gray-300 p-3 text-center text-gray-400" title="{{ __('parties.coming_soon') }}">
                            @include('site.partials.icon', ['name' => $icon, 'class' => 'h-5 w-5 mx-auto'])
                            <span class="block mt-1">{{ __('parties.actions.'.$act) }}</span>
                        </span>
                    @endforeach
                </div>
                <p class="help text-center">{{ __('parties.coming_soon_help') }}</p>
            </section>

            <section class="card" aria-labelledby="ledger-title">
                <h2 id="ledger-title" class="font-semibold">{{ __('parties.ledger_title') }}</h2>
                @if ($party->opening_amount > 0)
                    <table class="mt-3 w-full text-sm">
                        <thead class="text-left text-gray-500 border-b border-gray-100">
                            <tr><th class="py-2 font-normal">{{ __('parties.col_date') }}</th><th class="py-2 font-normal">{{ __('parties.col_detail') }}</th><th class="py-2 font-normal text-right">{{ __('parties.col_amount') }}</th></tr>
                        </thead>
                        <tbody>
                            <tr class="border-b border-gray-50">
                                <td class="py-2.5 whitespace-nowrap">{{ Display::date($party->opening_date) }}</td>
                                <td class="py-2.5">{{ __('parties.opening_row') }}<span class="block text-xs text-gray-500">{{ $party->opening_note }}</span></td>
                                <td @class(['py-2.5 text-right font-medium whitespace-nowrap', 'text-emerald-700' => $balance > 0, 'text-rose-700' => $balance < 0])>{{ $balance > 0 ? __('parties.receive') : __('parties.pay') }} {{ Display::money($balance) }}</td>
                            </tr>
                        </tbody>
                    </table>
                @else
                    <p class="text-sm text-gray-500 mt-2">{{ __('parties.no_entries') }}</p>
                @endif
                <p class="help">{{ __('parties.ledger_later') }}</p>
            </section>

            {{-- M34.01 Papers of this party (agreements, receipts). --}}
            @include('documents::partials.attached', ['owner' => $party, 'only' => 'papers'])
        </div>

        <aside class="space-y-4">
            <section class="card text-sm">
                <h2 class="font-semibold">{{ __('parties.section_info') }}</h2>
                <dl class="mt-3 space-y-3">
                    <div><dt class="text-gray-500">{{ __('parties.fields.mobile') }}</dt><dd class="font-medium">{{ $party->mobile ? Display::number(substr($party->mobile, 3)) : __('parties.no_mobile') }}</dd></div>
                    <div><dt class="text-gray-500">{{ __('parties.fields.village') }}</dt><dd class="font-medium">{{ $party->village ?: '—' }}</dd></div>
                    <div><dt class="text-gray-500">{{ __('parties.fields.address') }}</dt><dd class="font-medium">{{ $party->address ?: '—' }}</dd></div>
                    @if ($party->notes)<div><dt class="text-gray-500">{{ __('parties.fields.notes') }}</dt><dd>{{ $party->notes }}</dd></div>@endif
                    <div><dt class="text-gray-500">{{ __('parties.added_on') }}</dt><dd class="font-medium">{{ Display::date($party->created_at) }}</dd></div>
                </dl>
                @if ($party->mobile)
                    <a href="tel:{{ $party->mobile }}" class="btn-secondary w-full justify-center mt-4">@include('site.partials.icon', ['name' => 'call', 'class' => 'h-4 w-4']) {{ __('parties.call') }}</a>
                @endif
            </section>

            {{-- M10.03 App link (batch 8) --}}
            @includeIf('parties::partials.party_link', ['party' => $party])

            {{-- M10.06 Credit limit and dues age --}}
            <section class="card text-sm" aria-labelledby="credit-card-title">
                <h2 id="credit-card-title" class="font-semibold">{{ __('parties.section_credit_short') }}</h2>
                <dl class="mt-3 grid grid-cols-2 gap-3">
                    <div><dt class="text-gray-500">{{ __('parties.credit.due_now') }}</dt><dd @class(['font-semibold', 'text-emerald-700' => $credit['due'] > 0])>{{ $credit['due'] < 0 ? __('parties.credit.advance').' ' : '' }}{{ Money::show($credit['due']) }}</dd></div>
                    <div><dt class="text-gray-500">{{ __('parties.fields.credit_limit') }}</dt><dd class="font-medium">{{ $credit['limit'] === null ? __('parties.credit.no_limit') : Money::show($credit['limit']) }}</dd></div>
                    @if ($credit['room'] !== null)
                        <div><dt class="text-gray-500">{{ __('parties.credit.room') }}</dt><dd @class(['font-medium', 'text-red-700' => $credit['room'] < 0])>{{ $credit['room'] < 0 ? '−' : '' }}{{ Money::show($credit['room']) }}</dd></div>
                    @endif
                    <div><dt class="text-gray-500">{{ __('parties.fields.credit_days') }}</dt><dd class="font-medium">{{ $credit['days'] === null ? '—' : __('parties.credit.days', ['days' => Display::number($credit['days'])]) }}</dd></div>
                </dl>
                @if ($credit['oldest_age'] !== null)
                    <p @class(['mt-3 rounded-lg px-3 py-2', 'bg-red-50 text-red-800' => $credit['late'], 'bg-gray-50 text-gray-700' => ! $credit['late']])>
                        {{ $credit['late'] ? __('parties.credit.late', ['name' => $party->name, 'days' => Display::number($credit['oldest_age'])]) : __('parties.credit.age', ['days' => Display::number($credit['oldest_age'])]) }}
                    </p>
                @endif
                @if ($credit['over'])
                    <p class="mt-2 rounded-lg bg-amber-50 text-amber-900 px-3 py-2">{{ __('parties.credit.over_now') }}</p>
                @endif
                @allowed('core.party.ledger.view')
                    <a href="{{ route('panel.parties.dues_age') }}" class="btn-link !px-0 mt-2 inline-block">{{ __('parties.dues_age.open') }}</a>
                @endallowed
            </section>

            {{-- M13.10 Things bought from this party in instalments (batch 21) --}}
            @include('instalments::partials.party_line', ['party' => $party])
            {{-- Batch 26 (M42.06): the history in the salon. --}}
            @includeIf('salon_customers::partials.party_line', ['party' => $party])
            {{-- Batch 27 (M44.03): bookings of a travel agency and money paid ahead. --}}
            @includeIf('travel_bookings::partials.party_line', ['party' => $party])

            {{-- M10.05 SMS --}}
            <section class="card text-sm" aria-labelledby="sms-card-title">
                <h2 id="sms-card-title" class="font-semibold">{{ __('parties.section_sms') }}</h2>
                <ul class="mt-2 space-y-1 text-gray-700">
                    @if (! $party->mobile)
                        <li>{{ __('parties.reminder.skip.no_mobile', ['name' => $party->name]) }}</li>
                    @elseif ($party->sms_opt_out)
                        <li>{{ __('parties.sms_state.opt_out') }}</li>
                    @else
                        <li>{{ $party->sms_statement ? __('parties.sms_state.statement_on') : __('parties.sms_state.statement_off') }}</li>
                    @endif
                    @if ($lastSms)
                        <li class="text-gray-500">{{ __('parties.sms_state.last', ['date' => Display::date($lastSms->created_at), 'kind' => __('parties.reminder.kinds.'.$lastSms->kind), 'status' => __('parties.reminder.statuses.'.$lastSms->status)]) }}</li>
                    @endif
                </ul>
                @allowed('core.party.reminder.create')
                    {{-- Batch 50: a link to his account is with him. --}}
                    @if (($linkUntil = \App\Modules\Parties\Support\StatementLinks::until($party)) !== null)
                        <form method="POST" action="{{ route('panel.parties.statement_link_stop', $party) }}" class="mt-2 flex flex-wrap items-center justify-between gap-2">@csrf<span>{{ __('statement_links.live_until', ['date' => Display::date($linkUntil->timezone('Asia/Dhaka'))]) }}</span><button type="submit" class="btn-link !px-0 !text-red-700">{{ __('statement_links.stop') }}</button></form>
                    @endif
                    @if ($party->canGetSms() && $credit['due'] > 0)
                        <a href="{{ route('panel.parties.reminder_create', ['party' => [$party->id]]) }}" class="btn-secondary w-full justify-center mt-3">{{ __('parties.reminder.send_one') }}</a>
                    @endif
                @endallowed
            </section>

            {{-- M33.04 (batch 21) --}}
            @include('asset_care::partials.still_has', ['partyId' => (string) $party->getKey()])

            <section class="card text-sm space-y-2">
                @allowed('core.party.party.update')
                    @unless ($party->isArchived())
                        <a href="{{ route('panel.parties.edit', $party) }}" class="btn-primary w-full justify-center">{{ __('parties.edit') }}</a>
                        <form method="POST" action="{{ route('panel.parties.archive', $party) }}">@csrf<button class="btn-secondary w-full justify-center">{{ __('parties.archive') }}</button></form>
                        <p class="help">{{ __('parties.archive_help') }}</p>
                    @else
                        <form method="POST" action="{{ route('panel.parties.restore', $party) }}">@csrf<button class="btn-primary w-full justify-center">{{ __('parties.restore') }}</button></form>
                    @endunless
                @endallowed
                @allowed('core.party.party.delete')
                    <form method="POST" action="{{ route('panel.parties.destroy', $party) }}" onsubmit="return confirm(@js(__('parties.delete_confirm', ['name' => $party->name])))">@csrf @method('DELETE')<button class="btn-link !text-red-700 w-full justify-center">{{ __('parties.delete') }}</button></form>
                @endallowed
            </section>
        </aside>
    </div>
</x-layouts.panel>
