{{-- M67.02 "মেয়াদ": what is there, about when it was made, last day. Needs $rows (Shelf::of), $goods, $today, $mayWrite. Added by hand (batch 40). --}}
@php use App\Modules\BakeDays\Support\Shelf; use App\Modules\Stock\Support\Num; use App\Support\Access\Access; use App\Support\Display; $q = fn (int $milli) => Display::quantity(Num::format($milli, 3)); $date = fn (string $d) => Display::date(\Carbon\CarbonImmutable::parse($d)); $past = collect($rows)->sum('past'); @endphp
<x-layouts.panel :title="__('bake_days.shelf.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('bake_days.shelf.title') }}</h1>
    @include('bake_goods::partials.nav', ['at' => 'shelf'])
    @if ($rows === [])<p class="card max-w-xl text-gray-600">{{ __('bake_days.shelf.none') }}</p>
    @else
        <p class="mb-3 max-w-3xl text-sm text-gray-600">{{ __('bake_days.shelf.estimate') }}</p>
        @if ($past > 0 && $mayWrite)<p class="mb-3"><a class="btn-danger" href="{{ route('panel.bake_days.index', ['throw' => 1]) }}">{{ __('bake_days.shelf.throw') }}</a></p>@endif
        <ul class="card max-w-3xl divide-y divide-gray-100 !p-0">
            @foreach ($rows as $r)
                @php $unit = $r['good']->item->unitSymbol(); @endphp
                <li class="px-4 py-3"><p class="flex items-baseline justify-between gap-3"><span class="font-medium">{{ $r['good']->item->name }}</span><span class="shrink-0 text-sm">{{ __('bake_days.shelf.have', ['qty' => $q($r['have']).' '.$unit]) }}</span></p>
                    <ul class="mt-1 space-y-0.5 text-sm">@foreach ($r['parts'] as $p)<li @class(['flex flex-wrap justify-between gap-x-3', 'font-medium text-red-700' => $p['state'] === Shelf::PAST, 'text-amber-800' => $p['state'] === Shelf::LAST, 'text-gray-600' => ! in_array($p['state'], [Shelf::PAST, Shelf::LAST], true)])><span>{{ $q($p['qty']) }} {{ $unit }} · {{ $p['day'] === null ? __('bake_days.shelf.unknown_day') : __('bake_days.shelf.made_on', ['day' => $date($p['day'])]) }}</span>@if ($p['last'] !== null)<span>{{ $p['state'] === Shelf::GOOD ? __('bake_days.shelf.good', ['day' => $date($p['last'])]) : __('bake_days.shelf.'.$p['state']) }}</span>@endif</li>@endforeach</ul>
                    <p class="mt-1 flex flex-wrap gap-x-4 text-sm">@if ($r['good']->shelf_days === null)<span class="text-gray-600">{{ __('bake_days.shelf.no_days') }} @allowed('core.inventory.item.update')<a class="underline" href="{{ route('panel.bake_goods.edit', $r['good']->item_id) }}">{{ __('bake_days.shelf.write_days') }}</a>@endallowed</span>@endif
                        <a class="btn-link !px-0 !py-0" href="{{ route('panel.bake_days.label', array_filter(['item' => $r['good']->item_id, 'day' => $r['parts'][0]['day'] ?? null])) }}">{{ __('bake_days.shelf.label') }}</a></p></li>
            @endforeach
        </ul>
    @endif
    <p class="help mt-4 max-w-3xl">{{ __('bake_days.shelf.law') }}</p>
</x-layouts.panel>
