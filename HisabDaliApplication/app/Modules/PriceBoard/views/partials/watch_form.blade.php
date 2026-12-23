{{-- M29.02 Follow the price of this thing. Needs $subject, $unit, $watches (what the person follows of it), $choices (markets), $place, $market. Added by hand (batch 25). --}}
@php
    use App\Modules\MarketPrices\Support\PriceUnits; use App\Modules\PriceBoard\Support\BoardSettings;
    $w = $watches->firstWhere('price_market_id', $market?->getKey());
    $in = $w->unit ?? $unit;
    $sum = fn (?int $milli) => $milli === null ? null : rtrim(rtrim(number_format(PriceUnits::toPaisa($milli, $in) / 100, 2, '.', ''), '0'), '.');
@endphp
<section class="card mb-4 max-w-2xl" id="follow" aria-labelledby="follow-title">
    <h2 id="follow-title" class="font-semibold">{{ __($w ? 'price_board.watch.change' : 'price_board.watch.add') }}</h2>
    <p class="mb-3 text-sm text-gray-600">{{ __('price_board.watch.add_help') }}</p>
    @error('watch')<p class="alert-error" role="alert">{{ $message }}</p>@enderror
    <form method="POST" action="{{ route('panel.market_prices.watch', $subject) }}" class="space-y-3" novalidate>
        @csrf
        <x-form.select name="market" :label="__('price_board.watch.fields.market')" :value="$market?->getKey()" :options="['' => __('price_board.watch.around', ['place' => $place->label()])] + $choices->mapWithKeys(fn ($m) => [$m->getKey() => $m->label().', '.$m->placeLabel()])->all()" />
        <x-form.checkbox name="news_on" :label="__('price_board.watch.fields.news_on')" :checked="$w->news_on ?? true" />
        <x-form.number name="percent" :label="__('price_board.watch.fields.percent')" :value="$w->percent ?? BoardSettings::get('percent_start')" :decimals="0" required />
        <div class="grid gap-3 sm:grid-cols-3">
            <x-form.select name="unit" :label="__('price_board.watch.per_unit')" :value="$in" :options="collect($subject->units())->mapWithKeys(fn ($u) => [$u => PriceUnits::label($u)])->all()" />
            <x-form.number name="above" :label="__('price_board.watch.fields.above').' (৳)'" :value="$sum($w?->above_milli)" :help="__('price_board.watch.optional')" />
            <x-form.number name="below" :label="__('price_board.watch.fields.below').' (৳)'" :value="$sum($w?->below_milli)" :help="__('price_board.watch.optional')" />
        </div>
        <button type="submit" class="btn-primary">{{ __('price_board.watch.save') }}</button>
    </form>
</section>
