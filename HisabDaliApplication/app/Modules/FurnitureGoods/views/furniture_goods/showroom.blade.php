{{-- M71.04 Finished furniture on hand with price and since when it stands, selling it, and what was sold lately. Needs $room (Showroom::of), $soldDays. Added by hand (batch 42). --}}
@php use App\Modules\Stock\Support\Num; use App\Support\Access\Access; use App\Support\Access\CurrentBusiness; use App\Support\Display; use App\Modules\Reports\Support\ModuleSwitch;
    $b = CurrentBusiness::get(); $q = fn (int $milli) => Display::quantity(Num::format($milli, 3)); $here = collect($room['rows'])->filter(fn ($r) => $r['qty'] > 0); $gone = collect($room['rows'])->filter(fn ($r) => $r['qty'] <= 0); $sold = collect($room['rows'])->filter(fn ($r) => $r['sold'] > 0);
    $sell = Route::has('panel.sales.create') && Access::allows('core.sales.sale.create'); $counter = Route::has('panel.pos.index') && ModuleSwitch::on($b, 'M14') && Access::allows('commerce.pos.sale.create'); $plan = Route::has('panel.sale_plans.create') && Access::allows('commerce.furniture.plan.manage'); $make = Access::allows('commerce.furniture.make.record'); $edit = Access::allows('core.inventory.item.update');
@endphp
<x-layouts.panel :title="__('furniture_goods.showroom.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <h1 class="text-xl font-semibold sm:text-2xl">{{ __('furniture_goods.showroom.title') }}</h1>
        @if ($make && $room['rows'] !== [])<a href="{{ route('panel.furniture_makes.create', ['kind' => 'show']) }}" class="btn-primary">{{ __('furniture_goods.showroom.make') }}</a>@endif
    </div>
    @include('furniture_goods::partials.nav', ['at' => 'showroom'])

    @if ($room['rows'] === [])
        <div class="card max-w-3xl text-gray-600"><p>{{ __('furniture_goods.showroom.none') }}</p>@if (Access::allowsAny(['core.inventory.item.create', 'core.inventory.item.update']))<p class="mt-2"><a class="btn-secondary" href="{{ route('panel.furniture_goods.create', ['kind' => 'made']) }}">{{ __('furniture_goods.showroom.add') }}</a></p>@endif</div>
    @else
        @if ($here->isNotEmpty() && ($sell || $counter || $plan))<p class="mb-3 flex flex-wrap gap-2">@if ($sell)<a href="{{ route('panel.sales.create') }}" class="btn-secondary">{{ __('furniture_goods.showroom.sell') }}</a>@endif @if ($counter)<a href="{{ route('panel.pos.index') }}" class="btn-secondary">{{ __('furniture_goods.showroom.counter') }}</a>@endif @if ($plan)<a href="{{ route('panel.sale_plans.create') }}" class="btn-secondary">{{ __('furniture_goods.showroom.plan') }}</a>@endif</p>@endif

        <section class="mb-5 max-w-3xl"><h2 class="mb-2 font-semibold">{{ __('furniture_goods.showroom.have') }}</h2>
            @if ($here->isEmpty())<p class="card text-gray-600">{{ __('furniture_goods.showroom.empty') }}</p>
            @else
                <ul class="card divide-y divide-gray-100 !p-0">@foreach ($here as $r)
                    <li class="flex items-start justify-between gap-3 px-4 py-3">
                        <span class="min-w-0"><span class="font-medium">{{ $r['good']->item->name }}</span>@if ($r['good']->words() !== '')<span class="block text-sm text-gray-600">{{ Display::digits($r['good']->words()) }}</span>@endif
                            @if ($r['days'] !== null)<span class="block text-sm text-gray-600">{{ $r['days'] === 0 ? __('furniture_goods.showroom.today') : __('furniture_goods.showroom.days', ['days' => Display::digits((string) $r['days'])]) }}</span>@endif</span>
                        <span class="shrink-0 text-right"><span class="font-semibold">{{ $q($r['qty']) }} {{ $r['good']->item->unitSymbol() }}</span>
                            <span class="block text-sm">@if ($r['good']->item->sell_price !== null){{ __('furniture_goods.showroom.price', ['price' => Display::money($r['good']->item->sell_price)]) }}@elseif ($edit)<a class="underline" href="{{ route('panel.items.edit', $r['good']->item_id) }}">{{ __('furniture_goods.showroom.write_price') }}</a>@else{{ __('furniture_goods.showroom.no_price') }}@endif</span>@if ($plan)<a class="block py-1 text-sm underline" href="{{ route('panel.sale_plans.create', ['item' => $r['good']->item_id]) }}">{{ __('furniture_goods.showroom.plan') }}</a>@endif</span>
                    </li>@endforeach</ul>
                <p class="help mt-1">{{ __('furniture_goods.showroom.help') }}</p>
            @endif</section>

        <section class="mb-5 max-w-3xl"><h2 class="mb-2 font-semibold">{{ __('furniture_goods.showroom.sold', ['days' => Display::digits((string) $soldDays)]) }}</h2>
            @if ($sold->isEmpty())<p class="card text-sm text-gray-600">{{ __('furniture_goods.showroom.none_sold', ['days' => Display::digits((string) $soldDays)]) }}</p>
            @else<ul class="card divide-y divide-gray-100 !p-0 text-sm">@foreach ($sold as $r)<li class="flex justify-between gap-3 px-4 py-2"><span>{{ $r['good']->item->name }}</span><span class="font-semibold">{{ $q($r['sold']) }} {{ $r['good']->item->unitSymbol() }}</span></li>@endforeach</ul>@endif</section>
        @if ($gone->isNotEmpty())<p class="max-w-3xl text-sm text-gray-600">{{ __('furniture_goods.showroom.gone') }}: {{ $gone->map(fn ($r) => $r['good']->item->name)->implode(', ') }}</p>@endif
    @endif
</x-layouts.panel>
