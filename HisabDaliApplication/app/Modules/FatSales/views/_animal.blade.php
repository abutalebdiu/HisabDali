{{-- M59.04 One animal on the sale form: its price and weight. Needs $unit, $booked, $left, $waits, $price (agreed, or null). Added by hand (batch 36). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $id = (string) $unit->getKey(); $a = $booked->get($id); $kind = \App\Modules\FatCattle\Support\FatCattle::sortName($unit); @endphp
<div class="border-b border-gray-100 py-3" data-animal>
    <p class="font-medium">{{ $unit->asset->name }}<span class="text-sm font-normal text-gray-600">@if ($kind !== '') · {{ $kind }}@endif @if ($unit->tag && $unit->tag !== $unit->asset->name) · {{ $unit->tag }}@endif</span></p>
    @if ($a)<p class="text-sm text-amber-900">{{ __('fat_sales.booked_by', ['who' => $a->party->name, 'sum' => Money::show(max(0, $left[$id] ?? 0))]) }}@if ($a->agreed_paisa) · {{ __('fat_sales.agreed', ['sum' => Money::show($a->agreed_paisa)]) }}@endif</p>@endif
    @if (isset($waits[$id]))<p class="text-sm text-red-700">{{ __('fat_sales.waits', ['day' => Display::date(\Carbon\CarbonImmutable::parse($waits[$id]))]) }}</p>@endif
    <div class="mt-2 grid grid-cols-2 gap-3"><x-form.number :name="'rows['.$id.'][price]'" :label="__('fat_sales.fields.price')" :value="$price ? Money::toTaka($price) : null" :decimals="2" class="text-lg" /><x-form.number :name="'rows['.$id.'][kg]'" :label="__('fat_sales.fields.kg')" /></div>
    <p class="hidden text-sm text-gray-600" data-kilo data-word="{{ __('fat_sales.per_kilo') }}"></p>
</div>
