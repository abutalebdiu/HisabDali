{{-- M45.04 One material on one site, movement by movement. Needs $project, $item, $moves (null: nothing ever went there), $papers, $sees, $row. Added by hand (batch 28). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\Stock\Support\Num; use App\Modules\Stock\Support\StockQty; use App\Support\Access\CurrentBusiness; use App\Support\Display;
    $business = CurrentBusiness::get(); $text = fn ($n) => StockQty::text($item, is_int($n) ? Num::format($n, 3) : (string) $n, $business); $known = (array) __('con_materials.register.types');
@endphp
<x-layouts.panel :title="__('con_materials.register.title', ['item' => $item->name])">
    <p class="mb-2 text-sm"><a href="{{ route('panel.con_materials.site', $project) }}" class="btn-link !px-0">← {{ $project->name }}</a></p>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('con_materials.register.title', ['item' => $item->name]) }}</h1>
    @if ($row)<dl class="card mb-4 grid max-w-2xl grid-cols-2 gap-3 text-sm sm:grid-cols-5">@foreach (['came', 'back', 'used', 'missing', 'now'] as $k)@continue($k === 'missing' && $row[$k] === 0)<div><dt class="text-gray-600">{{ __('con_materials.columns.'.$k) }}</dt><dd class="font-semibold tabular-nums">{{ $text($row[$k]) }}</dd></div>@endforeach</dl>@endif
    @if ($moves === null || $moves->isEmpty())<p class="card text-gray-600">{{ __('con_materials.register.none') }}</p>
    @else
        <ul class="card max-w-2xl divide-y divide-gray-100 p-0 text-sm">
            @foreach ($moves as $m)
                @php $paper = $papers[$m->source_type.'|'.$m->source_id] ?? null; @endphp
                <li class="flex items-start justify-between gap-3 px-4 py-3">
                    <div class="min-w-0"><p class="font-medium">{{ $known[$m->really] ?? $known['other'] }}@if ($paper) · <a href="{{ route('panel.con_materials.papers.show', $paper) }}" class="underline">{{ $paper->number() }}</a>@endif</p>
                        <p class="text-gray-600">{{ Display::date($m->occurred_on) }}@if ($m->movement_type === 'reversal') · {{ __('con_materials.register.back_of') }}@endif</p></div>
                    <div class="shrink-0 text-right tabular-nums"><p @class(['font-semibold', 'text-emerald-700' => (float) $m->qty_base > 0])>{{ (float) $m->qty_base > 0 ? '+' : '' }}{{ $text((string) $m->qty_base) }}</p><p class="text-xs text-gray-600">{{ __('con_materials.register.left', ['qty' => $text((string) $m->store_balance_after)]) }}</p>@if ($sees)<p class="text-xs text-gray-600">{{ Money::show(abs((int) $m->total_cost_paisa)) }}</p>@endif</div>
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $moves->links() }}</div>
    @endif
</x-layouts.panel>
