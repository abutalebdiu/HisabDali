{{-- M61.02 Sacks in the storage: search by slip, lot, mark or name, by room, or farmer by farmer. Needs $season, $seasons, $rooms, $room, $q, $by, $lots, $rows, $inside, $fit. Added by hand (batch 37). --}}
@php use App\Support\Display; $keep = array_filter(['season' => $season?->getKey(), 'room' => $room?->getKey(), 'q' => $q]); @endphp
<x-layouts.panel :title="__('cold_lots.title')">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-semibold sm:text-2xl">{{ __('cold_lots.title') }}</h1>
        @allowed('agri.rice_mill.storage.record')
        <span class="flex gap-2"><a href="{{ route('panel.cold_lots.create') }}" class="btn-primary !py-3">+ {{ __('cold_lots.new') }}</a><a href="{{ route('panel.cold_outs.index') }}" class="btn-secondary !py-3">{{ __('cold_lots.nav.outs') }}</a></span>
        @endallowed
    </div>
    @include('cold_lots::partials.nav', ['at' => 'lots'])
    @if ($season === null || $rooms->isEmpty())
        <section class="card max-w-2xl space-y-3">
            <p class="text-gray-700">{{ __('cold_lots.start') }}</p>
            @allowed('agri.rice_mill.storage.manage')
            <p class="flex flex-wrap gap-2">@if ($rooms->isEmpty())<a href="{{ route('panel.cold_rooms.create') }}" class="btn-primary">{{ __('cold_lots.first.add_room') }}</a>@endif @if ($season === null)<a href="{{ route('panel.cold_seasons.index') }}" class="btn-primary">{{ __('cold_lots.first.add_season') }}</a>@endif</p>
            @endallowed
        </section>
    @else
        <p class="card mb-4 text-lg"><span class="font-semibold">{{ __('cold_rooms.inside', ['n' => Display::number($inside)]) }}</span>@if ($fit > 0) <span class="text-sm text-gray-600">{{ __('cold_lots.of_fit', ['n' => Display::number($fit)]) }}</span>@endif</p>
        <form method="GET" action="{{ route('panel.cold_lots.index') }}" class="mb-3 grid grid-cols-2 gap-2 sm:flex sm:flex-wrap sm:items-end" role="search">
            <input type="search" name="q" value="{{ $q }}" placeholder="{{ __('cold_lots.search') }}" class="input col-span-2 sm:max-w-xs" aria-label="{{ __('cold_lots.search') }}">
            @if ($by === 'farmer')<input type="hidden" name="by" value="farmer">@else<select name="room" class="input sm:max-w-44" aria-label="{{ __('cold_lots.fields.room_id') }}"><option value="">{{ __('cold_lots.all_rooms') }}</option>@foreach ($rooms as $r)<option value="{{ $r->getKey() }}" @selected($room?->getKey() === $r->getKey())>{{ $r->name }} ({{ Display::number($r->inside) }})</option>@endforeach</select>@endif
            @if (count($seasons) > 1)<select name="season" class="input sm:max-w-44" aria-label="{{ __('cold_seasons.singular') }}">@foreach ($seasons as $id => $name)<option value="{{ $id }}" @selected($season->getKey() === $id)>{{ $name }}</option>@endforeach</select>@endif
            <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        </form>
        <p class="mb-3 flex gap-2 text-sm">@foreach (['lot', 'farmer'] as $k)<a href="{{ route('panel.cold_lots.index', ['by' => $k] + ($k === 'farmer' ? array_diff_key($keep, ['room' => 1]) : $keep)) }}" @if ($by === $k) aria-current="true" @endif @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $by === $k, 'border-gray-200 bg-white text-gray-600' => $by !== $k])>{{ __('cold_lots.by.'.$k) }}</a>@endforeach</p>
        @if ($by === 'farmer')
            @if ($rows === [])<p class="card text-gray-600">{{ $q === '' ? __('cold_lots.none') : __('ui.no_match') }}</p>@else
                <ul class="card divide-y divide-gray-100 !py-1">
                    @foreach ($rows as $r)
                        <li><a href="{{ route('panel.cold_lots.farmer', $r['party_id']) }}" class="flex items-start justify-between gap-3 py-2.5"><span class="min-w-0"><span class="font-medium">{{ $r['name'] }}</span><span class="block text-sm text-gray-600">{{ __('cold_lots.in_out', ['in' => Display::number($r['in']), 'out' => Display::number($r['out'])]) }}@if ($r['off'] > 0) · {{ __('cold_lots.off_n', ['n' => Display::number($r['off'])]) }}@endif</span></span><span class="shrink-0 font-semibold">{{ __('cold_lots.left_n', ['n' => Display::number($r['left'])]) }}</span></a></li>
                    @endforeach
                </ul>
            @endif
        @elseif ($lots->isEmpty())
            <p class="card text-gray-600">{{ $q === '' && $room === null ? __('cold_lots.none') : __('ui.no_match') }}</p>
        @else
            <ul class="card divide-y divide-gray-100 !py-1">
                @foreach ($lots as $lot)
                    <li><a href="{{ route('panel.cold_lots.show', $lot) }}" class="flex items-start justify-between gap-3 py-2.5">
                        <span class="min-w-0"><span class="font-medium">{{ $lot->party?->name }}</span><span class="block text-sm text-gray-600">{{ __('cold_lots.slip_n', ['n' => Display::number($lot->slip_no)]) }} · {{ $lot->goodsLabel() }} · {{ Display::date($lot->in_on) }}</span>@if ($lot->left > 0)<span class="block text-sm text-gray-600">{{ \App\Modules\ColdLots\Support\ColdLots::where($lot) }}</span>@endif</span>
                        <span class="shrink-0 text-right"><span class="font-semibold">{{ $lot->left > 0 ? __('cold_lots.n_sacks', ['n' => Display::number($lot->left)]) : __('cold_lots.all_out') }}</span>@if ($lot->left !== $lot->sacks)<span class="block text-xs text-gray-600">{{ __('cold_lots.came_n', ['n' => Display::number($lot->sacks)]) }}</span>@endif</span>
                    </a></li>
                @endforeach
            </ul>
            <div class="mt-4">{{ $lots->links() }}</div>
        @endif
    @endif
</x-layouts.panel>
