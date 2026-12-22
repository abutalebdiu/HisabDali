{{-- M16.05 Name a price for one product (/shop/products/{slug}/offer). Needs $listing, $rows (row id => variant with talk_min), $district, $why. Added by hand (batch 17). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\PriceOffers\Support\PriceOfferSettings; use App\Support\Display;
    $options = $rows->map(fn ($v) => $v->title().', '.Money::show((int) $v->price_now_paisa).' / '.$v->unitLabel().', '.__('price_offer.from_qty', ['qty' => $v->qtyText($v->talk_min)]))->all();
@endphp
<x-layouts.shop :title="__('price_offer.ask')">
    <div class="mx-auto max-w-2xl rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
        <a href="{{ route('shop.show', $listing->slug) }}" class="text-sm font-medium text-emerald-700 hover:underline">← {{ $listing->title() }}</a>
        <h1 class="mt-2 text-xl font-bold text-gray-900">{{ __('price_offer.ask') }}</h1>
        <p class="mt-1 text-sm text-gray-600">{{ __('price_offer.ask_help', ['hours' => Display::number((int) PriceOfferSettings::get('offer_hours')), 'buy' => Display::number((int) PriceOfferSettings::get('buy_hours'))]) }}</p>
        @if ($why !== null)
            <p class="mt-4 rounded-xl bg-gray-50 px-4 py-3 text-sm text-gray-700">{{ $why->userMessage() }}</p>
        @else
            <form method="POST" action="{{ route('shop.offer.store', $listing->slug) }}" class="mt-5 space-y-4" novalidate>
                @csrf
                @error('offer')<p class="error" role="alert">{{ $message }}</p>@enderror
                @if ($rows->count() === 1)
                    <input type="hidden" name="variant" value="{{ $rows->keys()->first() }}">
                    <p class="rounded-xl bg-gray-50 px-4 py-3 text-sm">{{ reset($options) }}</p>
                    @error('variant')<p class="error">{{ $message }}</p>@enderror
                @else
                    <x-form.select name="variant" :label="__('price_offer.fields.variant')" :options="$options" required />
                @endif
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-form.number name="qty" :label="__('price_offer.fields.qty')" :value="$rows->count() === 1 ? rtrim(rtrim((string) $rows->first()->talk_min, '0'), '.') : null" :decimals="3" required />
                    <x-form.number name="rate" :label="__('price_offer.fields.rate')" :help="__('price_offer.rate_help')" required />
                </div>
                @include('price_offers::partials.place')
                <button type="submit" class="btn-primary h-11">{{ __('price_offer.send') }}</button>
            </form>
        @endif
    </div>
</x-layouts.shop>
