{{--
    M10.01 Parties and dues: list (PG-A36). Totals মোট পাবো / মোট দেবো,
    role chips, due filters, sort, search by name or the last digits of
    the number, one card per party that reads well on a phone.
    BN-09: balances are the earlier balance until the ledger exists.
--}}
@php
    use App\Support\Display;
    $keep = fn (array $change) => route('panel.parties.index', array_filter(array_replace(['role' => $role, 'filter' => $filter, 'sort' => $sort === 'name' ? null : $sort, 'q' => $search ?: null], $change)));
@endphp

<x-layouts.panel :title="__('parties.title')">
    <div class="flex flex-wrap items-start justify-between gap-3 mb-1">
        <h1 class="text-xl sm:text-2xl font-semibold">{{ __('parties.title') }}</h1>
        @allowed('core.party.party.create')
        <a href="{{ route('panel.parties.create', array_filter(['role' => $role])) }}" class="btn-primary">@include('site.partials.icon', ['name' => 'plus', 'class' => 'h-4 w-4']) {{ __('parties.new') }}</a>
        @endallowed
    </div>
    <p class="text-sm text-gray-600 mb-3 max-w-2xl">{{ __('parties.intro') }}</p>

    {{-- Batch 5: dues age (M10.06), SMS reminders and their settings (M10.05). --}}
    <div class="flex flex-wrap gap-2 mb-4 text-sm">
        @allowed('core.party.ledger.view')
            <a href="{{ route('panel.parties.dues_age') }}" class="btn-secondary !py-1.5">@include('site.partials.icon', ['name' => 'clock', 'class' => 'h-4 w-4']) {{ __('parties.dues_age.title') }}</a>
        @endallowed
        @allowed('core.party.reminder.create')
            <a href="{{ route('panel.parties.reminder_create') }}" class="btn-secondary !py-1.5">@include('site.partials.icon', ['name' => 'chat', 'class' => 'h-4 w-4']) {{ __('parties.reminder.send_now') }}</a>
            <a href="{{ route('panel.parties.reminders') }}" class="btn-link !py-1.5">{{ __('parties.reminder.title') }}</a>
        @endallowed
        @allowed('core.party.reminder.update')
            <a href="{{ route('panel.parties.reminder_settings') }}" class="btn-link !py-1.5">{{ __('parties.reminder_settings.title') }}</a>
        @endallowed
    </div>

    @if ($missed > 0)
        {{-- BR-M10.05-01: "SMS balance নেই, N জনকে reminder যায়নি" --}}
        <a href="{{ route('panel.parties.reminders') }}" class="block rounded-xl border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 mb-4">
            {{ __('parties.reminder.missed_banner', ['count' => Display::number($missed)]) }}
        </a>
    @endif

    {{-- Totals (PG-A36 header) --}}
    <div class="grid grid-cols-2 sm:grid-cols-3 gap-3 mb-4">
        <div class="card !p-4">
            <p class="text-xs text-gray-500 flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-emerald-500"></span>{{ __('parties.total_receive') }}</p>
            <p class="text-lg sm:text-xl font-semibold text-emerald-700 mt-0.5">{{ Display::money($totals['receive']) }}</p>
            <p class="text-xs text-gray-500">{{ __('parties.total_receive_help') }}</p>
        </div>
        <div class="card !p-4">
            <p class="text-xs text-gray-500 flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-rose-500"></span>{{ __('parties.total_pay') }}</p>
            <p class="text-lg sm:text-xl font-semibold text-rose-700 mt-0.5">{{ Display::money($totals['pay']) }}</p>
            <p class="text-xs text-gray-500">{{ __('parties.total_pay_help') }}</p>
        </div>
        <div class="card !p-4 col-span-2 sm:col-span-1">
            <p class="text-xs text-gray-500">{{ __('parties.total_count') }}</p>
            <p class="text-lg sm:text-xl font-semibold mt-0.5">{{ Display::number($totals['count']) }} {{ __('parties.people') }}</p>
            <p class="text-xs text-gray-500">{{ __('parties.sample_note') }}</p>
        </div>
    </div>

    {{-- Role chips --}}
    <nav aria-label="{{ __('parties.fields.roles') }}" class="flex gap-2 overflow-x-auto pb-2 -mx-4 px-4 sm:mx-0 sm:px-0 mb-2">
        <a href="{{ $keep(['role' => null]) }}" @class(['shrink-0 rounded-full px-3 py-1.5 text-sm border', 'bg-emerald-600 text-white border-emerald-600' => ! $role, 'bg-white border-gray-200 text-gray-700' => $role]) @if (! $role) aria-current="page" @endif>{{ __('parties.all') }}</a>
        @foreach ($offered as $key)
            <a href="{{ $keep(['role' => $key]) }}" @class(['shrink-0 rounded-full px-3 py-1.5 text-sm border flex items-center gap-1.5', 'bg-emerald-600 text-white border-emerald-600' => $role === $key, 'bg-white border-gray-200 text-gray-700' => $role !== $key]) @if ($role === $key) aria-current="page" @endif>
                {{ __('parties.roles.'.$key) }}
                <span @class(['text-xs', 'text-white/80' => $role === $key, 'text-gray-400' => $role !== $key])>{{ Display::number($roleCounts[$key] ?? 0) }}</span>
            </a>
        @endforeach
    </nav>

    {{-- Due filters, sort and search --}}
    <div class="flex flex-col sm:flex-row sm:items-center gap-2 mb-4">
        <div class="flex gap-1 rounded-xl bg-white border border-gray-200 p-1 w-fit">
            @foreach (\App\Modules\Parties\Controllers\PartyController::FILTERS as $key)
                <a href="{{ $keep(['filter' => $filter === $key ? null : $key]) }}" @class(['px-3 py-1 rounded-lg text-sm whitespace-nowrap', 'bg-gray-900 text-white' => $filter === $key, 'text-gray-700 hover:bg-gray-100' => $filter !== $key])>{{ __('parties.filters.'.$key) }}</a>
            @endforeach
        </div>
        <form method="GET" action="{{ route('panel.parties.index') }}" class="flex flex-wrap sm:flex-nowrap gap-2 flex-1" role="search">
            @if ($role)<input type="hidden" name="role" value="{{ $role }}">@endif
            @if ($filter)<input type="hidden" name="filter" value="{{ $filter }}">@endif
            <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('parties.search_placeholder') }}" class="input w-full sm:flex-1" aria-label="{{ __('ui.search') }}">
            <select name="sort" class="input flex-1 sm:flex-none sm:w-36" aria-label="{{ __('parties.sort_label') }}" onchange="this.form.submit()">
                @foreach (\App\Modules\Parties\Controllers\PartyController::SORTS as $key)
                    <option value="{{ $key }}" @selected($sort === $key)>{{ __('parties.sorts.'.$key) }}</option>
                @endforeach
            </select>
            <button type="submit" class="btn-secondary shrink-0 !px-3 hidden sm:inline-flex" aria-label="{{ __('ui.search') }}">@include('site.partials.icon', ['name' => 'search', 'class' => 'h-4 w-4'])</button>
        </form>
    </div>

    @if ($parties->isEmpty())
        <div class="card text-center py-10 text-gray-600">
            <p>{{ $search === '' && ! $role && ! $filter ? __('parties.none_yet') : __('ui.no_match') }}</p>
            @if ($search !== '' || $role || $filter)
                <a href="{{ route('panel.parties.index') }}" class="btn-link mt-2 inline-block">{{ __('ui.clear') }}</a>
            @endif
        </div>
    @else
        <ul class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            @foreach ($parties as $party)
                @php $balance = $party->balance(); @endphp
                <li class="min-w-0">
                    <a href="{{ route('panel.parties.show', $party) }}" class="card !p-4 flex items-start gap-3 overflow-hidden hover:border-emerald-300 transition">
                        <span class="h-11 w-11 shrink-0 rounded-full bg-gray-100 grid place-items-center font-semibold text-gray-700">{{ mb_substr($party->name, 0, 1) }}</span>
                        <span class="min-w-0 flex-1">
                            <span class="flex items-start justify-between gap-2">
                                <span class="font-medium truncate">{{ $party->name }}</span>
                                @if ($balance > 0)
                                    <span class="shrink-0 text-sm font-semibold text-emerald-700">{{ __('parties.receive') }} {{ Display::money($balance) }}</span>
                                @elseif ($balance < 0)
                                    <span class="shrink-0 text-sm font-semibold text-rose-700">{{ __('parties.pay') }} {{ Display::money($balance) }}</span>
                                @else
                                    <span class="shrink-0 text-sm text-gray-400">{{ __('parties.settled') }}</span>
                                @endif
                            </span>
                            <span class="mt-1 flex flex-wrap gap-1">
                                @foreach (array_diff($party->roleKeys(), $hidden) as $key)
                                    <span class="rounded-full bg-indigo-50 text-indigo-700 px-2 py-0.5 text-xs">{{ __('parties.roles.'.$key) }}</span>
                                @endforeach
                            </span>
                            <span class="mt-1 block text-xs text-gray-500 truncate">
                                {{ $party->mobile ? Display::number('•••••••'.$party->mobileLast4()) : __('parties.no_mobile') }}
                                @if ($party->village) · {{ $party->village }} @endif
                                @if ($party->opening_date) · {{ __('parties.last_entry', ['date' => Display::date($party->opening_date)]) }} @endif
                            </span>
                        </span>
                    </a>
                </li>
            @endforeach
        </ul>

        <div class="mt-4">{{ $parties->links() }}</div>
    @endif
</x-layouts.panel>
