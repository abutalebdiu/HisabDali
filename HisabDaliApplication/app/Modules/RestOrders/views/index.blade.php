{{-- M82.02 The floor (/panel/rest_orders): tables by place, free or with minutes and sum, parcels and deliveries. A table with two orders shows both. Needs Floor::of(). Added by hand (batch 46). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $takes = Access::allows('service.restaurant.order.record'); $boss = Access::allows('service.restaurant.menu.manage');
@endphp
<x-layouts.panel :title="__('rest_orders.title')">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-3"><h1 class="text-xl font-semibold sm:text-2xl">{{ __('rest_orders.title') }}</h1>
        @if ($takes)<div class="flex gap-2"><a href="{{ route('panel.rest_orders.create', ['kind' => 'parcel']) }}" class="btn-primary !py-3">{{ __('rest_orders.floor.new_parcel') }}</a><a href="{{ route('panel.rest_orders.create', ['kind' => 'delivery']) }}" class="btn-secondary !py-3">{{ __('rest_orders.floor.new_delivery') }}</a></div>@endif</div>

    @if ($tables === 0)<p class="card mb-5 max-w-2xl">{{ __('rest_orders.floor.no_tables') }} @if ($boss)<a href="{{ route('panel.rest_tables.many') }}" class="btn-link">{{ __('rest_orders.floor.make_tables') }}</a>@endif</p>
    @else<p class="mb-3 text-gray-700">{{ __('rest_orders.floor.busy', ['n' => Display::number($busy), 'all' => Display::number($tables)]) }}</p>@endif

    @foreach ($places as $place => $rows)
        <section class="mb-5">@if ($place !== '')<h2 class="mb-2 font-semibold">{{ $place }}</h2>@endif
            <ul class="grid grid-cols-2 gap-2 sm:grid-cols-4 lg:grid-cols-6">
                @foreach ($rows as $row)<li class="flex">
                    @if ($row->orders->isEmpty())
                        @if ($takes)<a href="{{ route('panel.rest_orders.create', ['kind' => 'table', 'table' => $row->table->id]) }}" class="card block w-full !p-3 hover:border-emerald-600">@else<div class="card w-full !p-3">@endif
                            <span class="text-xl font-semibold">{{ $row->table->label() }}</span><span class="block text-sm text-gray-600">{{ __('rest_orders.floor.free') }}@if ($row->table->seats) · {{ __('rest_tables.seats_n', ['n' => Display::number($row->table->seats)]) }}@endif</span>
                        @if ($takes)</a>@else</div>@endif
                    @else
                        <div class="w-full rounded-xl border border-amber-300 bg-amber-50 p-3 shadow-sm"><span class="text-xl font-semibold">{{ $row->table->label() }}</span>@if ($row->orders->count() > 1) <span class="text-sm">{{ __('rest_orders.floor.two', ['n' => Display::number($row->orders->count())]) }}</span>@endif
                            @foreach ($row->orders as $o)@include('rest_orders::partials.tile', ['o' => $o, 'many' => $row->orders->count() > 1])@endforeach</div>
                    @endif
                </li>@endforeach
            </ul></section>
    @endforeach

    <section class="mb-5"><h2 class="mb-2 font-semibold">{{ __('rest_orders.floor.away') }}</h2>
        @if ($away->isEmpty())<p class="text-sm text-gray-600">{{ __('rest_orders.floor.away_none') }}</p>
        @else<ul class="grid grid-cols-2 gap-2 sm:grid-cols-4 lg:grid-cols-6">@foreach ($away as $o)<li class="rounded-xl border border-amber-300 bg-amber-50 p-3 shadow-sm"><span class="text-lg font-semibold">{{ $o->order->place() }}</span>@if ($o->order->party)<span class="block truncate text-sm">{{ $o->order->party->name }}</span>@endif @if ($o->order->goes_to)<span class="block truncate text-sm text-gray-700">{{ $o->order->goes_to }}</span>@endif
            @include('rest_orders::partials.tile', ['many' => false])</li>@endforeach</ul>@endif</section>

    <p class="flex flex-wrap gap-x-4 gap-y-2 text-sm"><a href="{{ route('panel.rest_orders.day') }}" class="btn-link !px-0">{{ __('rest_orders.floor.day') }}</a>
        @if (Access::allows('service.restaurant.kitchen.record'))<a href="{{ route('panel.rest_kitchen.index') }}" class="btn-link !px-0">{{ __('rest_orders.floor.kitchen') }}</a>@endif
        @if ($boss)<a href="{{ route('panel.rest_orders.settings') }}" class="btn-link !px-0">{{ __('rest_orders.floor.settings') }}</a>@endif</p>
</x-layouts.panel>
