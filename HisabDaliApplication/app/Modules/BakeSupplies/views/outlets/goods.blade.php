{{-- M67.04 What an outlet usually takes and its own prices, from a day on. Needs $outlet, $items, $terms, $common, $today. Written by hand (batch 40). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\SchoolOrders\Support\Goods; @endphp
<x-layouts.panel :title="__('bake_supplies.goods.title')">
    <a href="{{ route('panel.bake_outlets.show', $outlet->id) }}" class="btn-link !px-0">← {{ $outlet->label() }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ __('bake_supplies.goods.title') }}</h1>
    <p class="mb-3 text-sm text-gray-600">{{ __($outlet->isShop() ? 'bake_supplies.goods.intro' : 'bake_supplies.goods.intro_own') }}</p>
    @if ($items->isEmpty())<p class="card max-w-2xl text-gray-600">{{ __('bake_orders.no_goods') }}</p>@else
        <form method="POST" action="{{ route('panel.bake_outlets.goods.store', $outlet->id) }}" class="max-w-2xl space-y-4" novalidate>@csrf
            @include('bake_orders::partials.errors')
            <ul class="card divide-y divide-gray-100 !py-1">@foreach ($items as $id => $item)<li class="flex items-start justify-between gap-3 py-3"><div class="min-w-0"><input type="hidden" name="goods[{{ $id }}][usual]" value="0"><x-form.checkbox :name="'goods['.$id.'][usual]'" :label="$item->name.' ('.$item->unitSymbol().')'" :checked="$terms[$id]['usual'] ?? false" />@if ($outlet->isShop())<p class="text-xs text-gray-600">{{ ($common[$id] ?? null) ? __('bake_supplies.goods.common', ['sum' => Money::show($common[$id])]) : __('bake_supplies.goods.no_common') }}</p>@endif</div>
                @if ($outlet->isShop())<div class="w-32 shrink-0"><x-form.number :name="'goods['.$id.'][price]'" :aria-label="$item->name.': '.__('bake_supplies.fields.price')" :placeholder="__('bake_supplies.fields.price')" :value="Goods::taka($terms[$id]['price'] ?? null)" :decimals="2" /></div>@endif</li>@endforeach</ul>
            <section class="card max-w-xs"><x-form.date name="from_on" :label="__('bake_supplies.fields.from_on')" :value="$today" required /></section>
            <button type="submit" class="btn-primary !py-3">{{ __('ui.save') }}</button>
        </form>
    @endif
</x-layouts.panel>
