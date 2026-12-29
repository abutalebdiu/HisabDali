{{-- M67.03 Orders for events: needed soon first, late ones red. Started from "php artisan hisab:crud bake_orders", then hand-edited (batch 40). Needs $orders, $figures, $tab, $open, $any, $mayManage, $formats. --}}
@php use App\Modules\BakeOrders\Support\OrderReport; use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('bake_orders.title')">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3"><h1 class="text-xl font-semibold sm:text-2xl">{{ __('bake_orders.title') }}</h1>@if ($mayManage)<a href="{{ route('panel.bake_orders.create') }}" class="btn-primary">+ {{ __('bake_orders.add') }}</a>@endif</div>
    @include('bake_orders::partials.nav', ['at' => 'orders'])
    @if (! $any)
        <p class="card max-w-2xl text-gray-600">{{ __('bake_orders.none') }}</p>
    @else
        <div class="mb-3 flex flex-wrap gap-2 text-sm print:hidden" role="group">@foreach (\App\Modules\BakeOrders\Support\OrderBook::TABS as $t)<a href="{{ route('panel.bake_orders.index', ['tab' => $t]) }}" @if ($t === $tab) aria-current="true" @endif @class(['rounded-lg border px-3 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $t === $tab, 'border-gray-200 bg-white text-gray-600' => $t !== $tab])>{{ __('bake_orders.tabs.'.$t) }}@if ($t === 'open') ({{ Display::number($open) }})@endif</a>@endforeach</div>
        @include('livestock_books::partials.formats', ['url' => fn (string $f) => route('panel.bake_orders.index', ['tab' => $tab, 'export' => $f])])
        @if ($orders->isEmpty())<p class="card text-gray-600">{{ __('bake_orders.none_here') }}</p>@else
            <ul class="card divide-y divide-gray-100 !py-1">@foreach ($orders as $order) @php $of = $figures[$order->id]; @endphp
                <li><a href="{{ route('panel.bake_orders.show', $order->id) }}" class="flex items-start justify-between gap-3 py-3"><span class="min-w-0"><span class="font-semibold underline decoration-gray-300">{{ $order->customer() }}</span>
                    <span @class(['block text-sm', 'text-red-700' => $of['late'], 'text-gray-700' => ! $of['late']])>{{ OrderReport::when($order->needed_on->toDateString(), $order->hour()) }}</span>
                    <span class="block text-xs text-gray-600">{{ $order->number() }} · {{ __('bake_orders.options.occasion.'.$order->occasion) }} · {{ __('bake_orders.options.given_how.'.$order->given_how) }}</span><span class="mt-1 block space-x-1">@include('bake_orders::partials.state')</span></span>
                    <span class="shrink-0 text-right"><span class="block font-semibold">{{ Money::show($of['total']) }}</span>@if ($of['due'] > 0)<span class="block text-xs text-amber-700">{{ __('bake_orders.sums.due') }} {{ Money::show($of['due']) }}</span>@elseif ($of['over'] > 0)<span class="block text-xs text-red-700">{{ __('bake_orders.sums.over') }} {{ Money::show($of['over']) }}</span>@endif</span></a></li>
            @endforeach</ul>
            <div class="mt-4">{{ $orders->links() }}</div>
        @endif
    @endif
</x-layouts.panel>
