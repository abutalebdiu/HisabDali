{{-- M70.04 One production order with everything it cost. Needs $order, $c (ProductCosts::order), $f (FactoryFigures::order), $costs, $sees, $mayRecord, $me. Written by hand (batch 42). --}}
@php
    use App\Modules\CoreReports\Support\Fmt; use App\Modules\Ledger\Support\Money; use App\Modules\Stock\Support\Num; use App\Modules\Stock\Support\StockQty; use App\Support\Access\Access; use App\Support\Display;
    $unit = $order->item->unitSymbol(); $code = Display::digits((string) $order->operation->code); $b = \App\Support\Access\CurrentBusiness::get(); $t = fn ($i, int $n) => StockQty::text($i, Num::format($n, 3), $b); $written = (int) $costs->sum('total_paisa');
@endphp
<x-layouts.panel :title="$code">
    <a href="{{ route('panel.factory_costs.show', $order->item_id) }}" class="btn-link !px-0">← {{ $order->item->name }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ __('factory_costs.order.title') }}: {{ $code }}</h1>
    <p class="mb-3 text-sm text-gray-600">{{ $order->item->name }} · {{ __('factory_orders.states.'.$order->state) }} · {{ __('factory_costs.made', ['qty' => Fmt::qty($c['good'], $unit)]) }} @allowed('commerce.factory.order.view')· <a class="underline" href="{{ route('panel.factory_orders.show', $order->id) }}">{{ __('factory_costs.order.back') }}</a>@endallowed</p>
    <section class="card mb-4 max-w-3xl">@if ($c['one'] !== null)<p class="mb-2 flex justify-between gap-3 text-lg font-semibold"><span>{{ __('factory_costs.one', ['unit' => $unit]) }}</span><span>{{ Money::show($c['one']) }}</span></p>@else<p class="mb-2 text-sm text-amber-800">{{ __('factory_costs.no_good') }}</p>@endif
        @include('factory_costs::partials.parts')</section>
    @if ($sees && $f['materials'] !== [])
        <section class="card mb-4 max-w-3xl !p-0"><h2 class="px-4 pt-3 font-semibold">{{ __('factory_costs.order.materials') }}</h2><ul class="divide-y divide-gray-100 text-sm">@foreach ($f['materials'] as $m)<li class="flex justify-between gap-3 px-4 py-2"><span>{{ $m['item']->name }}@if ($m['by_list'] !== null)<span class="block text-gray-600">{{ __('factory_costs.order.plan', ['qty' => $t($m['item'], $m['by_list'])]) }}</span>@endif</span><span class="shrink-0 text-right"><span class="block">{{ __('factory_costs.order.used', ['qty' => $t($m['item'], $m['used'])]) }}</span><span class="text-gray-600">{{ Money::show($m['paisa']) }}</span></span></li>@endforeach</ul></section>
    @endif
    <h2 class="mb-2 font-semibold">{{ __('factory_costs.order.costs') }}</h2>
    @if ($mayRecord && $order->state !== 'cancelled')<p class="mb-2 print:hidden"><a class="btn-secondary" href="{{ route('panel.factory_costs.create', ['order' => $order->id]) }}">+ {{ __('factory_costs.order.add') }}</a></p>@endif
    @if ($costs->isEmpty())<p class="card max-w-3xl text-sm text-gray-600">{{ __('factory_costs.order.none') }}</p>@else @include('factory_costs::partials.entries')@endif
    @if ($c['others'] !== $written)<p class="mt-2 max-w-3xl text-sm text-gray-600">{{ __('factory_costs.order.elsewhere', ['sum' => Money::signed($c['others'] - $written)]) }}</p>@endif
    <p class="mt-3 max-w-3xl text-sm text-gray-600">{{ __('factory_costs.twice') }}</p>
</x-layouts.panel>
