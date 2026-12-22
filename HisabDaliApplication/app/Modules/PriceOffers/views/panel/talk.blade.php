{{-- M16.05 May the price of this product be talked about (/panel/price_offers/listing/{listing})? Needs $listing, $talks (by row id), $prices (row id => paisa). Added by hand (batch 17). --}}
@php use App\Modules\Ledger\Support\Money; @endphp
<x-layouts.panel :title="__('price_offer.talk.title')">
    <a href="{{ route('panel.online_listings.show', $listing) }}" class="btn-link !px-0">← {{ $listing->title() }}</a>
    <h1 class="mt-2 text-xl font-semibold sm:text-2xl">{{ __('price_offer.talk.title') }}</h1>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('price_offer.talk.intro') }}</p>
    <form method="POST" action="{{ route('panel.price_offers.talk.save', $listing) }}" class="max-w-3xl space-y-4" novalidate>
        @csrf
        @method('PUT')
        @foreach ($listing->variants as $variant)
            @php $talk = $talks[(string) $variant->id] ?? null; $name = 'rows['.$variant->id.']'; $price = $prices[(string) $variant->id]; $min = (string) ($talk?->min_qty ?? $variant->min_order); @endphp
            <section class="card">
                <h2 class="font-semibold">{{ $variant->title() }}@if ($price !== null) <span class="text-sm font-normal text-gray-600">{{ Money::show($price) }} / {{ $variant->unitLabel() }}</span>@endif</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-form.checkbox :name="$name.'[is_on]'" :label="__('price_offer.talk.on')" :checked="(bool) $talk?->is_on" />
                    <x-form.number :name="$name.'[min_qty]'" :label="__('price_offer.talk.min_qty').' ('.$variant->unitLabel().')'" :value="rtrim(rtrim($min, '0'), '.')" :decimals="3" required />
                    <x-form.number :name="$name.'[lowest]'" :label="__('price_offer.talk.lowest')" :value="$talk?->lowest_paisa === null ? null : Money::toTaka($talk->lowest_paisa)" :help="__('price_offer.talk.lowest_help')" />
                    <x-form.checkbox :name="$name.'[auto_accept]'" :label="__('price_offer.talk.auto')" :checked="(bool) $talk?->auto_accept" :help="__('price_offer.talk.auto_help')" />
                </div>
            </section>
        @endforeach
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
