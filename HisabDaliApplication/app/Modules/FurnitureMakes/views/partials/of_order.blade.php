{{-- M71.02 What went into one order, for the page of the order (FurnitureOrders). Needs $operation (the order's); sums only for who may see costs. Added by hand (batch 42). --}}
@php
    use App\Modules\FurnitureGoods\Support\FurnitureSettings; use App\Modules\FurnitureMakes\Support\Uses; use App\Modules\Ledger\Support\Money; use App\Modules\Stock\Support\Num; use App\Support\Access\Access; use App\Support\Display;
    $useMay = Access::allows('commerce.furniture.make.view'); $useRows = $useMay ? Uses::rows((string) $operation->getKey()) : []; $useMoney = FurnitureSettings::seesCost(); $useWrite = $useMay && Access::allows('commerce.furniture.make.record') && Uses::open((string) $operation->getKey());
@endphp
@if ($useMay)
<section class="card mb-4 max-w-3xl !p-0" aria-label="{{ __('furniture_makes.of_order.title') }}">
    <h2 class="flex items-center justify-between gap-3 px-4 pt-3 font-semibold"><span>{{ __('furniture_makes.of_order.title') }}</span>@if ($useWrite)<a class="btn-link !px-0 text-sm font-normal" href="{{ route('panel.furniture_makes.create', ['kind' => 'use', 'order' => $operation->getKey()]) }}">+ {{ __('furniture_makes.of_order.add') }}</a>@endif</h2>
    @if ($useRows === [])<p class="px-4 pb-3 pt-1 text-sm text-gray-600">{{ __('furniture_makes.of_order.none') }}</p>
    @else
        <ul class="divide-y divide-gray-100 text-sm">@foreach ($useRows as $use)<li class="px-4 py-2"><a class="flex justify-between gap-3 text-gray-600 hover:underline" href="{{ route('panel.furniture_makes.show', $use['make']) }}"><span>{{ Display::date($use['make']->day) }}</span>@if ($useMoney)<span>{{ Money::show($use['paisa']) }}</span>@endif</a>
            <span class="block">{{ collect($use['lines'])->map(fn ($l) => $l['name'].' '.Display::quantity(Num::format($l['qty'], 3)).' '.$l['unit'])->implode(', ') }}</span></li>@endforeach
            @if ($useMoney)<li class="flex justify-between gap-3 px-4 py-2 font-semibold"><span>{{ __('furniture_makes.of_order.all') }}</span><span>{{ Money::show(array_sum(array_column($useRows, 'paisa'))) }}</span></li>@endif</ul>
    @endif
</section>
@endif
