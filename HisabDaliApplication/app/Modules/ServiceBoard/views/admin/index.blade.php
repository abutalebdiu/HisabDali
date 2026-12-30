{{-- M81.15 The board of bookings of services (/admin/service_board): what needs a hand first. Needs $board (Board), $rows, $counts (by tab), $queues (what else waits), $kinds, $districts. Added by hand (batch 23). --}}
@php
    use App\Modules\ServiceBoard\Support\BoardRules; use App\Modules\ServiceBoard\Support\BoardWords; use App\Modules\ServiceBookings\Models\ServiceBooking; use App\Modules\ServiceBookings\Support\BookingWords as W; use App\Support\Display;
    $t = fn (string $key, array $fill = []) => __('service_board.'.$key, $fill);
    $keep = $board->keep();
    $hours = ['quotes' => 'quote_hours', 'bills' => 'bill_days'][$board->tab] ?? null;
    $states = collect(ServiceBooking::STATES)->mapWithKeys(fn ($s) => [$s => __('service_booking.states.'.$s)])->all();
@endphp
<x-layouts.admin :title="$t('title')">
    <h1 class="text-xl font-semibold">{{ $t('title') }}</h1>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ $t('intro') }} <a href="{{ route('admin.service_contracts.index') }}" class="text-indigo-700 hover:underline">{{ __('service_contracts.admin.link') }}</a></p>

    @if ($queues !== [])
        <nav class="mb-4 flex flex-wrap gap-2" aria-label="{{ $t('queues_title') }}">
            @foreach ($queues as $key => $queue)
                <a href="{{ $queue['url'] }}" @class(['rounded-xl border px-4 py-2 text-sm', 'border-amber-300 bg-amber-50 text-amber-900' => $queue['count'] > 0, 'border-gray-200 bg-white text-gray-600' => $queue['count'] === 0])>{{ $t('queues.'.$key) }}: <span class="font-semibold">{{ Display::number($queue['count']) }}</span></a>
            @endforeach
        </nav>
    @endif

    @include('sellers::partials.status_tabs', ['route' => 'admin.service_board.index', 'statuses' => $t('tabs'), 'status' => $board->tab, 'counts' => $counts, 'keep' => $keep])
    <p class="mb-4 max-w-3xl text-sm text-gray-600">{{ $t('tab_help.'.$board->tab, ['n' => $hours === null ? '' : Display::number((int) BoardRules::get($hours))]) }}</p>

    <form method="GET" action="{{ route('admin.service_board.index') }}" class="card mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4" role="search">
        <input type="hidden" name="status" value="{{ $board->tab }}">
        @if ($board->provider)<input type="hidden" name="provider" value="{{ $board->provider->number }}">@endif
        <div class="sm:col-span-2 lg:col-span-4"><label for="q" class="label">{{ __('ui.search') }}</label><input type="search" id="q" name="q" value="{{ $board->search }}" placeholder="{{ $t('search') }}" class="input"></div>
        @foreach (['state' => $states, 'kind' => $kinds, 'district' => $districts] as $key => $list)
            <div><label for="{{ $key }}" class="label">{{ $t('filters.'.$key) }}</label>
                <select id="{{ $key }}" name="{{ $key }}" class="input"><option value="">{{ $t('any') }}</option>@foreach ($list as $value => $label)<option value="{{ $value }}" @selected($board->{$key} === (string) $value)>{{ $label }}</option>@endforeach</select></div>
        @endforeach
        <div><label for="day" class="label">{{ $t('filters.day') }}</label><input type="date" id="day" name="day" value="{{ $board->day }}" class="input"></div>
        <div class="flex items-end gap-2">
            <button type="submit" class="btn-secondary">{{ $t('show') }}</button>
            @if ($keep !== [])<a href="{{ route('admin.service_board.index', ['status' => $board->tab]) }}" class="btn-link">{{ __('ui.clear') }}</a>@endif
        </div>
    </form>
    @if ($board->provider)<p class="mb-4 text-sm">{{ $t('only_provider', ['name' => $board->provider->name]) }}</p>@endif

    @if ($rows->isEmpty())
        <p class="card text-gray-600">{{ $keep !== [] ? __('ui.no_match') : ($board->tab === 'all' ? $t('empty') : $t('empty_tab')) }}</p>
    @else
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>{{ $t('columns.number') }}</th><th>{{ $t('columns.what') }}</th><th>{{ $t('columns.when') }}</th><th>{{ $t('columns.provider') }}</th><th>{{ $t('columns.buyer') }}</th><th>{{ $t('columns.waits') }}</th></tr></thead>
                <tbody>
                    @foreach ($rows as $row)
                        @php $at = $board->moment($row); $late = $at !== null && $at->copy()->subMinutes($board->tab === 'waiting' ? (int) BoardRules::get('soon_minutes') : 0)->isPast(); @endphp
                        <tr>
                            <td class="whitespace-nowrap"><a href="{{ route('admin.service_board.show', $row->number) }}" class="font-mono text-indigo-700 hover:underline">{{ $row->number }}</a><span class="block text-xs text-gray-500">{{ $states[$row->state] }}</span></td>
                            <td>{{ $row->words() }}<span class="block text-xs text-gray-500">{{ $row->item?->category?->label() }}</span></td>
                            <td class="whitespace-nowrap">{{ W::when($row->day, $row->slot) }}<span class="block text-xs text-gray-500">{{ W::place($row->district, $row->upazila) }}</span></td>
                            <td>{{ $row->provider_name }}</td>
                            <td class="whitespace-nowrap">{{ $row->buyer_name }}<span class="block text-xs text-gray-500">{{ Display::digits($row->maskedMobile()) }}</span></td>
                            <td @class(['whitespace-nowrap', 'font-semibold text-rose-700' => $late])>{{ $board->tab === 'all' ? W::time($row->created_at) : BoardWords::waits($at) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $rows->links() }}</div>
    @endif
</x-layouts.admin>
