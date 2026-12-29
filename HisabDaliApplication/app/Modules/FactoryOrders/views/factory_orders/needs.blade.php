{{-- M70.02 "কী কী লাগবে": materials of all open orders together. Needs $needs (FactoryFigures::needs), $orders, $without (orders without a list), $made (ids of goods and parts made here), $mayBuy. Added by hand (batch 41). --}}
@php use App\Modules\Stock\Support\Num; use App\Modules\Stock\Support\StockQty; use App\Support\Display; $b = \App\Support\Access\CurrentBusiness::get(); $t = fn ($i, int $milli) => StockQty::text($i, Num::format($milli, 3), $b); @endphp
<x-layouts.panel :title="__('factory_orders.needs.title')">
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ __('factory_orders.needs.title') }}</h1>
    <p class="mb-3 max-w-3xl text-sm text-gray-600">{{ __('factory_orders.needs.intro', ['n' => Display::number($orders->count())]) }}</p>
    @include('factory_goods::partials.nav', ['at' => 'needs'])
    @if ($needs === [])<p class="card max-w-xl text-gray-600">{{ __('factory_orders.needs.none') }}</p>
    @else
        <ul class="card max-w-3xl divide-y divide-gray-100 !p-0 text-sm">@foreach ($needs as $m)<li class="flex justify-between gap-3 px-4 py-3"><span class="min-w-0"><span class="font-medium">{{ $m['item']->name }}</span><span class="block text-gray-600">{{ __('factory_orders.needs.have', ['qty' => $t($m['item'], $m['have'])]) }} · {{ __('factory_orders.needs.orders', ['n' => Display::number($m['orders'])]) }}</span></span>
            <span class="shrink-0 text-right"><span class="font-semibold">{{ __('factory_orders.needs.need', ['qty' => $t($m['item'], $m['need'])]) }}</span>@if ($m['short'] > 0)<span class="block text-red-700">{{ __('factory_orders.needs.short', ['qty' => $t($m['item'], $m['short'])]) }}</span>@if (in_array((string) $m['item']->id, $made, true))@allowed('commerce.factory.order.record')<a class="underline" href="{{ route('panel.factory_orders.create', ['item' => $m['item']->id]) }}">{{ __('factory_boms.order') }}</a>@endallowed @elseif ($mayBuy)<a class="underline" href="{{ route('panel.purchases.create', ['item' => $m['item']->id]) }}">{{ __('factory_goods.buy') }}</a>@endif @else<span class="block text-gray-600">{{ __('factory_orders.needs.enough') }}</span>@endif</span></li>@endforeach</ul>
        <p class="mt-4 text-sm"><a class="btn-link !px-0" href="{{ route('panel.factory_orders.needs_print') }}">{{ __('factory_orders.paper.print') }}</a></p>
    @endif
    @if ($without->isNotEmpty())<p class="help mt-3 max-w-3xl">{{ __('factory_orders.needs.without') }} @foreach ($without as $o)<a class="underline" href="{{ route('panel.factory_orders.show', $o) }}">{{ $o->item->name }} ({{ Display::digits((string) $o->operation->code) }})</a>@if (! $loop->last), @endif @endforeach</p>@endif
</x-layouts.panel>
