{{-- M67.02 Waste of some days by good, by reason, paper by paper. Needs $w (DayReport::waste), $period, $money. Added by hand (batch 40). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\Stock\Support\Num; use App\Support\Access\Access; use App\Support\Display; $keep = $period->query(); $q = fn (int $milli) => Display::quantity(Num::format($milli, 3)); $papers = Access::allows('core.inventory.stock.view'); @endphp
<x-layouts.panel :title="__('bake_days.waste.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('bake_days.waste.title') }}</h1>
    @include('bake_goods::partials.nav', ['at' => 'waste'])
    @include('bake_goods::partials.period', ['url' => route('panel.bake_days.waste'), 'keep' => []])
    @if ($w['papers']->isEmpty())<p class="card max-w-xl text-gray-600">{{ __('bake_days.waste.none') }}</p>
    @else
        <section class="card mb-4 max-w-3xl !p-0"><h2 class="flex justify-between gap-3 px-4 pt-3 font-semibold"><span>{{ __('bake_days.waste.goods') }}</span>@if ($money)<span>{{ __('bake_days.waste.all', ['sum' => Money::show($w['paisa'])]) }}</span>@endif</h2><ul class="divide-y divide-gray-100 text-sm">
            @foreach ($w['goods'] as $g)<li class="flex justify-between gap-3 px-4 py-2"><span>{{ $g['name'] }}@if ($g['pct'] !== null)<span class="block text-gray-600">{{ __('bake_days.waste.share', ['pct' => Display::quantity($g['pct'])]) }}</span>@endif</span><span class="shrink-0 text-right"><span class="font-semibold">{{ $q($g['qty']) }} {{ $g['unit'] }}</span>@if ($money)<span class="block text-gray-600">{{ Money::show($g['paisa']) }}</span>@endif</span></li>@endforeach
        </ul></section>
        <section class="card mb-4 max-w-3xl !p-0"><h2 class="px-4 pt-3 font-semibold">{{ __('bake_days.waste.reasons') }}</h2><ul class="divide-y divide-gray-100 text-sm">
            @foreach ($w['reasons'] as $k => $r)<li class="flex justify-between gap-3 px-4 py-2"><span>{{ __('bake_days.reasons.'.$k) }}</span><span class="shrink-0 text-right">{{ __('bake_days.waste.times', ['n' => Display::number($r['n'])]) }}@if ($money)<span class="block text-gray-600">{{ Money::show($r['paisa']) }}</span>@endif</span></li>@endforeach
        </ul></section>
        <section class="card mb-4 max-w-3xl !p-0"><h2 class="px-4 pt-3 font-semibold">{{ __('bake_days.waste.papers') }}</h2><ul class="divide-y divide-gray-100 text-sm">
            @foreach ($w['papers'] as $r)<li class="flex justify-between gap-3 px-4 py-2"><span>{{ Display::date(\Carbon\CarbonImmutable::parse($r->entry_date)) }} · {{ $r->good->item->name }}<span class="block text-gray-600">{{ __('bake_days.reasons.'.$r->reason) }}@if ($papers) · <a class="underline" href="{{ route('panel.stock.paper', $r->id) }}">{{ Display::digits((string) $r->number) }}</a>@endif</span></span><span class="shrink-0 font-semibold">{{ Display::quantity($r->qty_base) }} {{ $r->good->item->unitSymbol() }}</span></li>@endforeach
        </ul></section>
        <p class="help max-w-3xl">{{ __('bake_days.undo_help') }} @if ($money){{ __('bake_days.waste.help') }}@endif</p>
        <p class="mt-4 flex flex-wrap gap-x-5 text-sm"><a class="btn-link !px-0" href="{{ route('panel.bake_days.print', ['what' => 'waste'] + $keep) }}">{{ __('bake_batches.paper.print') }}</a>@if (Access::allows('core.report.report.export'))<a class="btn-link !px-0" href="{{ route('panel.bake_days.export', ['what' => 'waste'] + $keep) }}">{{ __('bake_batches.paper.excel') }}</a>@endif</p>
    @endif
    @if (Access::allows('commerce.bakery.batch.record'))<p class="mt-4"><a class="btn-secondary" href="{{ route('panel.bake_days.index') }}">{{ __('bake_days.waste.write') }}</a></p>@endif
</x-layouts.panel>
