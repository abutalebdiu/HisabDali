{{-- M59.05 "If you sold now": a price, or a price of a kilo and the weight; nothing is written. Needs $unit, $r (FatResults), $estimates (Weights), $price, $perKilo, $kg, $if, $least. Added by hand (batch 36). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; use Carbon\CarbonImmutable; @endphp
<section class="card mb-4 max-w-3xl print:hidden" id="if" aria-label="{{ __('fat_profit.if.title') }}">
    <h2 class="font-semibold">{{ __('fat_profit.if.title') }}</h2><p class="help">{{ __('fat_profit.if.help') }}</p>
    <p class="mt-2">{{ __('fat_profit.if.least') }} <strong class="text-lg">{{ Money::show($least) }}</strong>@if ($kg !== null && $least > 0) <span class="text-sm text-gray-600">({{ __('fat_profit.if.least_kg', ['taka' => Money::show((int) ceil($least / (float) $kg)), 'kg' => Display::quantity((float) $kg)]) }})</span>@endif</p>
    <form method="GET" action="{{ route('panel.fat_profit.show', $unit->getKey()) }}#if" class="mt-2 grid grid-cols-2 items-end gap-3 sm:grid-cols-4">
        <div class="col-span-2 sm:col-span-1"><x-form.number name="price" :label="__('fat_profit.if.price')" :value="$price" class="text-lg" /></div>
        <x-form.number name="per_kg" :label="__('fat_profit.if.per_kg')" :value="$perKilo" class="text-lg" /><x-form.number name="kg" :label="__('fat_profit.if.kg')" :value="$kg" class="text-lg" />
        <button type="submit" class="btn-secondary col-span-2 sm:col-span-1">{{ __('fat_profit.if.button') }}</button>
    </form>
    @if ($r->weight['last_on'] ?? null)<p class="help">{{ __('fat_profit.if.weight_on', ['day' => Display::date(CarbonImmutable::parse($r->weight['last_on']))]) }}@if ($estimates['last']) {{ __('fat_weights.estimate') }}@endif</p>@endif
    @if ($if !== null)
        <p class="mt-3 text-sm">{{ __('fat_profit.if.sale', ['sale' => Money::show($if['sale']), 'cost' => Money::signed($r->money['cost'])]) }}</p>
        <p @class(['mt-1 font-semibold', 'text-emerald-700' => $if['left'] >= 0, 'text-red-700' => $if['left'] < 0])>{{ __($if['left'] >= 0 ? 'fat_profit.if.left' : 'fat_profit.if.short', ['left' => Money::show(abs($if['left']))]) }}</p>
    @elseif ($perKilo !== null)<p class="mt-2 text-sm text-amber-800">{{ __('fat_profit.if.no_weight') }}</p>@endif
</section>
