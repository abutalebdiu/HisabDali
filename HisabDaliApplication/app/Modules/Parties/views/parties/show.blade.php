{{--
    M10.01 Party detail: balance, roles, contact, the earlier balance,
    and the actions edit, archive/restore and delete (Owner).
    The full ledger PG-A38 is M10.02 (next); BN-09 explains the balance.
--}}
@php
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
                            @foreach ($party->roleKeys() as $key)
                                <span class="rounded-full bg-indigo-50 text-indigo-700 px-2 py-0.5 text-xs">{{ __('parties.roles.'.$key) }}</span>
                            @endforeach
                            @if ($party->isArchived())
                                <span class="rounded-full bg-gray-200 text-gray-700 px-2 py-0.5 text-xs">{{ __('parties.filters.archived') }}</span>
                            @endif
                        </div>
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
