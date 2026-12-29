{{-- M70.05 Orders of buyers: due soon first, late ones red. Started from "php artisan hisab:crud factory_buyer_orders", then hand-edited (batch 42). Needs $orders, $figures, $tab, $counts, $any, $mayManage, $formats. --}}
@php use App\Modules\FactoryBuyers\Support\BuyerBook; use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('factory_buyers.title')">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3"><h1 class="text-xl font-semibold sm:text-2xl">{{ __('factory_buyers.title') }}</h1>@if ($mayManage)<a href="{{ route('panel.factory_buyers.create') }}" class="btn-primary">+ {{ __('factory_buyers.add') }}</a>@endif</div>
    @include('factory_buyers::partials.nav', ['at' => 'orders'])
    @if (! $any)
        <p class="card max-w-2xl text-gray-600">{{ __('factory_buyers.none') }}</p>
    @else
        <div class="mb-3 flex flex-wrap gap-2 text-sm print:hidden" role="group">@foreach (BuyerBook::TABS as $t)<a href="{{ route('panel.factory_buyers.index', ['tab' => $t]) }}" @if ($t === $tab) aria-current="true" @endif @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $t === $tab, 'border-gray-200 bg-white text-gray-600' => $t !== $tab, 'text-red-700' => $t === 'late' && $counts['late'] > 0])>{{ __('factory_buyers.tabs.'.$t) }}@if (isset($counts[$t])) ({{ Display::number($counts[$t]) }})@endif</a>@endforeach</div>
        @include('livestock_books::partials.formats', ['url' => fn (string $f) => route('panel.factory_buyers.index', ['tab' => $tab, 'export' => $f])])
        @if ($orders->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('factory_buyers.none_here') }}</p>@else
            <ul class="card max-w-3xl divide-y divide-gray-100 !py-1">@foreach ($orders as $order) @php $of = $figures[$order->id]; @endphp
                <li><a href="{{ route('panel.factory_buyers.show', $order->id) }}" class="flex items-start justify-between gap-3 py-3"><span class="min-w-0"><span class="font-semibold underline decoration-gray-300">{{ $order->buyer() }}</span>
                    <span @class(['block text-sm', 'text-red-700' => $of['late'], 'text-gray-700' => ! $of['late']])>{{ Display::date($order->needed_on) }}</span>
                    <span class="block text-xs text-gray-600">{{ implode(' · ', array_filter([$order->number(), $order->buyer_number ? __('factory_buyers.his_number', ['n' => $order->buyer_number]) : null])) }}</span><span class="mt-1 block space-x-1">@include('factory_buyers::partials.state')</span></span>
                    <span class="shrink-0 text-right"><span class="block font-semibold">{{ Money::show($of['total']) }}</span>@if ($of['due'] > 0)<span class="block text-xs text-amber-700">{{ __('factory_buyers.sums.due') }} {{ Money::show($of['due']) }}</span>@endif @if ($of['over'] > 0)<span class="block text-xs text-red-700">{{ __('factory_buyers.sums.over') }} {{ Money::show($of['over']) }}</span>@endif</span></a></li>
            @endforeach</ul>
            <div class="mt-4 max-w-3xl">{{ $orders->links() }}</div>
        @endif
    @endif
</x-layouts.panel>
