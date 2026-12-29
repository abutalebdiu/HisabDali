{{-- M67.03 What has to be made for orders: by day and good, the first hour, what is there; the materials by recipe for who may read recipes. Needs $rows (by day), $span, $materials, $formats. Written by hand (batch 40). --}}
@php use App\Modules\CoreReports\Support\Fmt; use App\Modules\BakeOrders\Support\OrderReport; use App\Support\Display; @endphp
<x-layouts.panel :title="__('bake_orders.nav.to_make')">
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('bake_orders.nav.to_make') }}</h1>
    @include('bake_orders::partials.nav', ['at' => 'to_make'])
    <div class="mb-3 flex flex-wrap gap-2 text-sm print:hidden">@foreach (['today', 'tomorrow', 'week'] as $s)<a href="{{ route('panel.bake_orders.to_make', ['span' => $s]) }}" @if ($s === $span) aria-current="true" @endif @class(['rounded-lg border px-3 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $s === $span, 'border-gray-200 bg-white text-gray-600' => $s !== $span])>{{ __('bake_orders.spans.'.$s) }}</a>@endforeach</div>
    @include('livestock_books::partials.formats', ['url' => fn (string $f) => route('panel.bake_orders.to_make', ['span' => $span, 'export' => $f])])
    @forelse ($rows as $day => $goods)
        <h2 @class(['mb-2 text-lg font-semibold', 'text-red-700' => $goods[0]['late']])>{{ Fmt::date($day) }}@if ($goods[0]['late']) <span class="text-sm font-normal">{{ __('bake_orders.late') }}</span>@endif</h2>
        <ul class="card mb-4 max-w-2xl divide-y divide-gray-100 !py-1">@foreach ($goods as $r)<li class="flex items-start justify-between gap-3 py-3"><span><span class="font-medium">{{ $r['name'] }}</span><span class="block text-sm text-gray-600">{{ implode(' · ', array_filter([$r['first'] ? __('bake_orders.first_at', ['hour' => Display::digits($r['first'])]) : null, __('bake_orders.of_orders', ['n' => Display::number($r['orders'])])])) }}</span></span><span class="shrink-0 text-right"><span class="block text-xl font-semibold">{{ Fmt::qty($r['qty'], $r['unit']) }}</span><span @class(['block text-xs', 'text-amber-800' => $r['have'] < $r['qty'], 'text-gray-600' => $r['have'] >= $r['qty']])>{{ __('bake_orders.have', ['n' => Fmt::qty($r['have'], $r['unit'])]) }}</span></span></li>@endforeach</ul>
    @empty
        <p class="card max-w-2xl text-gray-600">{{ __('bake_orders.nothing_to_make') }}</p>
    @endforelse
    @if ($materials !== null && $materials['materials'] !== [])
        <h2 class="mb-1 text-lg font-semibold">{{ __('bake_orders.materials') }}</h2><p class="mb-2 text-sm text-gray-600">{{ __('bake_orders.materials_help') }}</p>
        <ul class="card max-w-2xl divide-y divide-gray-100 !py-1 text-sm">@foreach ($materials['materials'] as $m)<li class="flex justify-between gap-3 py-2.5"><span class="font-medium">{{ $m['item']->name }}</span><span class="text-right"><span class="block font-semibold">{{ Fmt::qty($m['base'], $m['item']->unitSymbol()) }}</span><span @class(['block text-xs', 'text-amber-800' => $m['have'] < $m['base'], 'text-gray-600' => $m['have'] >= $m['base']])>{{ __('bake_orders.have', ['n' => Fmt::qty($m['have'], $m['item']->unitSymbol())]) }}</span></span></li>@endforeach</ul>
    @endif
    @if ($materials !== null && $materials['without'] !== [])<p class="mt-2 text-sm text-gray-600">{{ __('bake_orders.no_recipe', ['goods' => $rows->flatten(1)->whereIn('item_id', $materials['without'])->pluck('name')->unique()->implode(', ')]) }}</p>@endif
</x-layouts.panel>
