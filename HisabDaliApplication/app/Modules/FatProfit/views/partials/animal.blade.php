{{-- M59.05 Profit of one animal in short, on its own page; only for who may see it. Needs $unit (LivestockUnit). Added by hand (batch 36). --}}
@php
    use App\Modules\FatProfit\Support\FatResults; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $fatR = Access::allows('agri.livestock.profit.view') ? FatResults::of(\App\Support\Access\CurrentBusiness::get(), collect([$unit]))->first() : null; $fatM = $fatR?->money;
@endphp
@if ($fatR !== null)
<section class="card mb-4 text-sm" aria-labelledby="fat-profit"><div class="flex flex-wrap items-center justify-between gap-2"><h2 id="fat-profit" class="text-base font-semibold">{{ __('fat_profit.title') }}</h2><a href="{{ route('panel.fat_profit.show', $unit->getKey()) }}" class="btn-link !px-0">{{ __('fat_profit.open') }}</a></div>
    @if ($fatR->there)<p class="mt-1">{{ __('fat_profit.if.least') }} <strong>{{ Money::show(FatResults::least($fatM)) }}</strong></p>
        <form method="GET" action="{{ route('panel.fat_profit.show', $unit->getKey()) }}#if" class="mt-2 flex items-end gap-2 print:hidden"><div class="grow"><x-form.number name="price" id="fat_if_price" :label="__('fat_profit.if.ask')" /></div><button type="submit" class="btn-secondary">{{ __('fat_profit.if.button') }}</button></form>
    @else<p class="mt-1">{{ __('fat_profit.cost') }} {{ Money::signed($fatM['cost']) }} · {{ __('fat_profit.got') }} {{ Money::signed($fatM['sold'] + $fatM['produce']) }} · <strong @class(['text-red-700' => $fatM['left'] < 0, 'text-emerald-700' => $fatM['left'] >= 0])>{{ __('fat_profit.left') }} {{ Money::signed($fatM['left']) }}</strong></p>@endif
    @if ($fatR->grown)<p class="mt-1 text-gray-600">{{ __('fat_profit.kilo_short', ['taka' => Money::show($fatR->grown->paisa)]) }}</p>@endif</section>
@endif
