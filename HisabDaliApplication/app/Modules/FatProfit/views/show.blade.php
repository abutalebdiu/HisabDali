{{-- M59.05 Cost and profit of one animal. Needs $unit, $r (FatResults), $estimates (Weights), $lotName, $price, $perKilo, $kg, $if, $least, $lines (UnitMoney::lines), $mayCost, $maySell. Added by hand (batch 36). --}}
@php
    use App\Modules\FatProfit\Support\AnimalResult; use App\Modules\Ledger\Support\Money; use App\Modules\Vouchers\Support\VoucherAccess; use App\Support\Display; use Carbon\CarbonImmutable;
    $m = $r->money; $day = fn (string $d) => Display::date(CarbonImmutable::parse($d)); $number = fn (float $n) => Display::quantity(round($n, 1));
@endphp
<x-layouts.panel :title="__('fat_profit.title').': '.$unit->label()">
    <a href="{{ route('panel.fat_profit.index', array_filter(['lot' => $r->lot])) }}" class="btn-link !px-0">← {{ __('fat_profit.title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ $unit->label() }}</h1>
    <p class="mb-3 text-sm text-gray-600">{{ implode(' · ', array_filter([$lotName, __('fat_profit.states.'.$r->state), __('fat_profit.from_to', ['from' => $day($r->since), 'to' => $r->there ? __('fat_profit.today') : $day($r->until), 'n' => Display::number($r->days)])])) }}</p>
    <dl class="mb-3 grid max-w-3xl grid-cols-3 gap-2 text-sm"><div class="card !p-3"><dt class="text-gray-600">{{ __('fat_profit.cost') }}</dt><dd class="text-base font-semibold sm:text-xl">{{ Money::signed($m['cost']) }}</dd></div><div class="card !p-3"><dt class="text-gray-600">{{ __('fat_profit.got') }}</dt><dd class="text-base font-semibold sm:text-xl">{{ Money::signed($m['sold'] + $m['produce']) }}</dd></div>
        <div class="card !p-3"><dt class="text-gray-600">{{ __($r->there ? 'fat_profit.left_yet' : 'fat_profit.left') }}</dt><dd @class(['text-base font-semibold sm:text-xl', 'text-red-700' => ! $r->there && $m['left'] < 0, 'text-emerald-700' => ! $r->there && $m['left'] >= 0])>{{ Money::signed($m['left']) }}</dd></div></dl>
    <div class="mb-4 flex flex-wrap gap-2 print:hidden">
        @if ($r->there && $maySell && Route::has('panel.fat_sales.create'))<a href="{{ route('panel.fat_sales.create', ['animal' => $unit->getKey()]) }}" class="btn-primary">{{ __('fat_profit.sell') }}</a>@endif
        @if ($r->there && $mayCost)<a href="{{ route('panel.expenses.create', ['asset' => $unit->asset_id]) }}" class="btn-secondary">{{ __('fat_profit.add_cost') }}</a>@endif
        @if (Route::has('panel.fat_cattle.show'))@allowed('agri.livestock.unit.view')<a href="{{ route('panel.fat_cattle.show', $unit->getKey()) }}" class="btn-secondary">{{ __('fat_profit.to_animal') }}</a>@endallowed @endif
        <button type="button" class="btn-secondary" onclick="window.print()">{{ __('reports.export.formats.pdf') }}</button>
    </div>
    <div class="grid max-w-3xl gap-4 md:grid-cols-2">
        <section class="card text-sm" aria-labelledby="costs"><h2 id="costs" class="font-semibold">{{ __('fat_profit.cost') }}</h2>
            <dl class="mt-1 divide-y divide-gray-100">@foreach (AnimalResult::COSTS as $c)<div class="flex justify-between gap-3 py-2"><dt>{{ __('fat_costs.columns.'.$c) }}</dt><dd>{{ Money::signed($m[$c]) }}</dd></div>@endforeach<div class="flex justify-between gap-3 py-2 font-semibold"><dt>{{ __('fat_profit.cost') }}</dt><dd>{{ Money::signed($m['cost']) }}</dd></div></dl>
            @if ($m['bought'] === 0)<p class="help">{{ __('fat_profit.no_price') }}</p>@endif</section>
        <section class="card text-sm" aria-labelledby="result"><h2 id="result" class="font-semibold">{{ __('fat_profit.result') }}</h2>
            <dl class="mt-1 divide-y divide-gray-100">
                @if ($m['sold_gross'] !== 0 || $m['sale_cost'] !== 0)<div class="flex justify-between gap-3 py-2"><dt>{{ __('fat_profit.price') }}</dt><dd>{{ Money::signed($m['sold_gross']) }}</dd></div><div class="flex justify-between gap-3 py-2"><dt>{{ __('fat_profit.sale_cost') }}</dt><dd>{{ Money::signed(-$m['sale_cost']) }}</dd></div>@endif
                @if ($m['produce'] !== 0)<div class="flex justify-between gap-3 py-2"><dt>{{ __('fat_profit.columns.produce') }}</dt><dd>{{ Money::signed($m['produce']) }}</dd></div>@endif
                @if (! $r->there)<div class="flex justify-between gap-3 py-2 font-semibold"><dt>{{ __('fat_profit.left') }}</dt><dd>{{ Money::signed($m['left']) }}</dd></div><div class="flex justify-between gap-3 py-2"><dt>{{ __('fat_profit.columns.per_day') }}</dt><dd>{{ Money::signed($r->per_day) }}</dd></div>@endif
                @if ($r->day_cost !== null)<div class="flex justify-between gap-3 py-2"><dt>{{ __('fat_profit.day_cost') }}</dt><dd>{{ Money::show($r->day_cost) }}</dd></div>@endif
                @if (($r->weight['gain'] ?? null) !== null)<div class="flex justify-between gap-3 py-2"><dt>{{ __('fat_profit.columns.grown_kg') }}</dt><dd>{{ __('fat_profit.kg', ['n' => $number((float) $r->weight['gain'])]) }}@if (in_array(true, $estimates, true)) {{ __('fat_weights.estimate') }}@endif</dd></div>@endif
                @if ($r->grown !== null)<div class="flex justify-between gap-3 py-2"><dt>{{ __('fat_profit.columns.kilo') }}</dt><dd class="text-right">{{ Money::show($r->grown->paisa) }}</dd></div>@endif</dl>
            @if ($r->grown !== null)<p class="help">{{ __('fat_profit.kilo_from', ['from' => $day($r->grown->from), 'to' => $day($r->grown->to), 'cost' => Money::show($r->grown->cost), 'kg' => $number($r->grown->kg)]) }}</p>@else<p class="help">{{ __('fat_profit.kilo_need') }}</p>@endif</section>
    </div>
    @if ($r->there)<div class="mt-4">@include('fat_profit::partials.if_sold')</div>@endif
    <p class="my-3 max-w-3xl text-xs text-gray-600">{{ __('fat_profit.notes') }}</p>
    <section class="card max-w-3xl" aria-labelledby="lines"><h2 id="lines" class="font-semibold">{{ __('dairy_costs.lines') }}</h2>
        @if ($lines->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ __('fat_profit.no_lines') }}</p>@endif
        <ul class="divide-y divide-gray-100 text-sm">@foreach ($lines as $l)<li class="flex justify-between gap-3 py-2"><span class="min-w-0"><span class="font-medium">{{ $day($l->day) }}</span> · {{ $l->heading }}@if ($l->said)<span class="block text-gray-600">{{ $l->said }}</span>@endif @if ($l->voucher_id && VoucherAccess::canView($l->voucher_type))<a href="{{ route('panel.vouchers.show', $l->voucher_id) }}" class="btn-link !px-0 text-xs">{{ $l->number }}</a>@endif</span><span @class(['shrink-0', 'text-emerald-700' => $l->income])>{{ $l->income ? '+' : '' }}{{ Money::signed($l->paisa) }}</span></li>@endforeach</ul></section>
</x-layouts.panel>
