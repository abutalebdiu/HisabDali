{{-- M45.04 All sites side by side, by material (/panel/con_materials/items). Needs $rows (MaterialReport::byItem), $sees, $formats. Added by hand (batch 28). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\Stock\Support\Num; use App\Modules\Stock\Support\StockQty; use App\Support\Access\CurrentBusiness; $business = CurrentBusiness::get(); $text = fn ($item, $n) => StockQty::text($item, Num::format($n, 3), $business); @endphp
<x-layouts.panel :title="__('con_materials.nav.items')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('con_materials.title') }}</h1>
    @include('con_materials::partials.nav', ['at' => 'items'])
    @if ($rows === [])<p class="card text-gray-600">{{ __('con_materials.sites.items_none') }}</p>
    @else
        <ul class="grid gap-3 lg:grid-cols-2">
            @foreach ($rows as $r)
                <li class="card">
                    <p class="flex items-start justify-between gap-3 font-semibold"><span class="min-w-0 break-words">{{ $r['item']->name }}</span><span class="shrink-0 text-right tabular-nums">{{ $text($r['item'], $r['now']) }}@if ($sees)<span class="block text-sm font-normal text-gray-600">{{ Money::signed($r['value']) }}</span>@endif</span></p>
                    <ul class="mt-2 divide-y divide-gray-100 text-sm">@foreach ($r['sites'] as $s)<li class="flex items-start justify-between gap-3 py-1.5"><a href="{{ route('panel.con_materials.register', [$s['project'], $r['item']]) }}" class="min-w-0 break-words hover:underline">{{ $s['project']->name }}</a><span class="shrink-0 text-right tabular-nums">{{ $text($r['item'], $s['now']) }}<span class="block text-xs text-gray-600">{{ __('con_materials.columns.used') }} {{ $text($r['item'], $s['used']) }}</span></span></li>@endforeach</ul>
                </li>
            @endforeach
        </ul>
        @include('con_materials::partials.formats', ['url' => fn (string $f) => route('panel.con_materials.items', ['export' => $f])])
    @endif
</x-layouts.panel>
