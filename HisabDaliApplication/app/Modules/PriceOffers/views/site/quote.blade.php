{{-- M16.05 Ask a shop for the price of several goods (/shop/quote). Needs $business, $products (row id => name and price), $first (row chosen at the start), $district, $query, $why. Added by hand (batch 17). --}}
@php use App\Modules\PriceOffers\Support\PriceOfferSettings; use App\Support\Display; @endphp
<x-layouts.shop :title="__('price_offer.ask_quote')">
    <div class="mx-auto max-w-3xl rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
        <h1 class="text-xl font-bold text-gray-900">{{ __('price_offer.ask_quote') }}</h1>
        <p class="mt-1 text-sm text-gray-600">{{ $business->name }}. {{ __('price_offer.quote_help', ['hours' => Display::number((int) PriceOfferSettings::get('offer_hours'))]) }}</p>
        @if ($why !== null)
            <p class="mt-4 rounded-xl bg-gray-50 px-4 py-3 text-sm text-gray-700">{{ $why->userMessage() }}</p>
        @else
            <form method="POST" action="{{ route('shop.quote.store') }}" class="mt-5 space-y-5" novalidate>
                @csrf
                @foreach ($query as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
                @error('offer')<p class="error" role="alert">{{ $message }}</p>@enderror
                @error('lines')<p class="error" role="alert">{{ $message }}</p>@enderror
                <fieldset class="space-y-3">
                    <legend class="label">{{ __('price_offer.from_list') }}</legend>
                    @for ($i = 0; $i < (int) PriceOfferSettings::get('quote_lines'); $i++)
                        <div class="grid gap-3 rounded-xl border border-gray-200 p-3 sm:grid-cols-4">
                            <div class="sm:col-span-2"><x-form.select :name="'lines['.$i.'][variant_id]'" :label="__('price_offer.fields.product')" :options="$products" :value="$i === 0 ? $first : null" /></div>
                            <x-form.number :name="'lines['.$i.'][qty]'" :label="__('price_offer.fields.qty')" :decimals="3" />
                            <x-form.number :name="'lines['.$i.'][rate]'" :label="__('price_offer.fields.rate_open')" />
                        </div>
                    @endfor
                </fieldset>
                <fieldset class="space-y-3">
                    <legend class="label">{{ __('price_offer.not_in_list') }}</legend>
                    @for ($i = 0; $i < (int) PriceOfferSettings::get('quote_words'); $i++)
                        <x-form.text :name="'words['.$i.']'" :label="__('price_offer.fields.words')" maxlength="200" />
                    @endfor
                </fieldset>
                @include('price_offers::partials.place')
                <button type="submit" class="btn-primary h-11">{{ __('price_offer.send') }}</button>
            </form>
        @endif
    </div>
</x-layouts.shop>
