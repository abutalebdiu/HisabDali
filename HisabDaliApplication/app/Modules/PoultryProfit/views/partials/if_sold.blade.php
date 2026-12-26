{{-- M57.05 "If you sold now": a price in, the rest worked out; nothing is written. Needs $flock, $r (FlockResult), $price, $weight, $if. Added by hand (batch 35). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; use Carbon\CarbonImmutable; $need = $if !== null && $r['money']['left'] < 0 ? (int) ceil(-$r['money']['left'] / $if['kg']) : null; @endphp
<section class="card mb-4 max-w-3xl print:hidden" id="if" aria-label="{{ __('poultry_profit.if.title') }}">
    <h2 class="font-semibold">{{ __('poultry_profit.if.title') }}</h2><p class="help">{{ __('poultry_profit.if.help') }}</p>
    <form method="GET" action="{{ route('panel.poultry_profit.show', $flock) }}#if" class="mt-2 grid grid-cols-2 items-end gap-3 sm:grid-cols-3">
        <x-form.number name="price" :label="__('poultry_profit.if.price')" :value="$price" class="text-lg" /><x-form.number name="weight" :label="__('poultry_profit.if.weight')" :value="$weight" class="text-lg" />
        <button type="submit" class="btn-secondary col-span-2 sm:col-span-1">{{ __('poultry_profit.if.button') }}</button>
    </form>
    @if ($r['now']['on'])<p class="help">{{ __('poultry_profit.if.weight_on', ['day' => Display::date(CarbonImmutable::parse($r['now']['on']))]) }}</p>@endif
    @if ($if !== null)
        <p class="mt-3 text-sm">{{ __('poultry_profit.if.sale', ['n' => Display::number($r['now']['alive']), 'kg' => Display::quantity(round($if['kg'], 2)), 'sale' => Money::show($if['sale'])]) }}</p>
        <p @class(['mt-1 font-semibold', 'text-emerald-700' => $if['left'] >= 0, 'text-red-700' => $if['left'] < 0])>{{ __($if['left'] >= 0 ? 'poultry_profit.if.left' : 'poultry_profit.if.short', ['left' => Money::show(abs($if['left']))]) }}</p>
        @if ($need)<p class="mt-1 text-sm text-gray-600">{{ __('poultry_profit.if.even', ['price' => Money::show($need)]) }}</p>@endif
    @elseif ($price !== null)<p class="mt-2 text-sm text-amber-800">{{ __('poultry_profit.if.no_weight') }}</p>@endif
</section>
