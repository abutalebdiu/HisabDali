{{-- M83.03 Prices of a piece, strip and box in one line. Needs $med. Added by hand (batch 46). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\MedGoods\Support\UnitPrices;
    $prices = array_filter(array_map(fn (string $u) => ($p = UnitPrices::of($med, $u)) === null ? null : __('med_goods.per', ['price' => Money::show($p), 'unit' => __('med_goods.units.'.$u)]), $med->units()));
@endphp
{{ $prices === [] ? __('med_goods.no_price') : implode(' · ', $prices) }}
