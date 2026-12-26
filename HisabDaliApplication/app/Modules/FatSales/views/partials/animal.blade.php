{{-- M59.04 On the page of an animal: sold where and to whom, or the button to sell. Money only for who may see it. Needs only $unit. Added by hand (batch 36). --}}
@php
    use App\Modules\FatSales\Support\FatSales; use App\Modules\FatSales\Support\FatSaleWords; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $maySell = Access::allows('agri.livestock.money.create'); $seesMoney = $maySell || Access::allows('agri.livestock.profit.view'); $sold = $unit->asset->isActive() ? null : FatSales::ofUnit($unit);
@endphp
@if ($sold)
    <section class="card mb-4" aria-label="{{ __('fat_sales.one') }}"><h2 class="font-semibold">{{ __('fat_sales.sold_on', ['day' => Display::date($sold->trade->done_on)]) }}</h2>
        <p class="text-sm text-gray-600">{{ FatSaleWords::place($sold) }}@if ($seesMoney && $sold->trade->party) · {{ $sold->trade->party->name }}@endif @if ($seesMoney) · {{ Money::show($sold->trade->total_paisa) }}@endif</p>
        @if ($sold->stays())<p class="text-sm text-amber-900">{{ __('fat_sales.stay.until', ['day' => Display::date($sold->keep_until)]) }}@if ($sold->keep_words) · {{ $sold->keep_words }}@endif</p>@endif
        @if ($seesMoney)<a class="btn-link !px-0" href="{{ route('panel.fat_sales.show', $sold->sale_key) }}">{{ __('ui.view') }}</a>@endif</section>
@elseif ($maySell && $unit->asset->isActive())
    <p class="mb-4 flex flex-wrap gap-2"><a class="btn-primary" href="{{ route('panel.fat_sales.create', ['animal' => $unit->getKey()]) }}">{{ __('fat_sales.sell_this') }}</a><a class="btn-secondary" href="{{ \App\Modules\FatSales\Controllers\FatSaleController::adUrl($unit) }}" target="_blank" rel="noopener">{{ __('fat_sales.ad') }}</a></p>
@endif
