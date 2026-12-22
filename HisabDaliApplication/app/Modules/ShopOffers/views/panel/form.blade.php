{{-- M21.02 One offer (/panel/shop_offers/create, …/edit). Needs $offer, $begun (only the name and last day change), $products (id => name and price), $picked, $campaigns, $limit (percent this person may give, null = no limit). Added by hand (batch 18). --}}
@php
    use App\Modules\ShopOffers\Models\ShopOffer; use App\Modules\Stock\Support\Num; use App\Support\Display;
    $title = __($offer->exists ? 'shop_offer.edit' : 'shop_offer.new');
    $plain = fn (?int $n) => $n === null ? null : rtrim(rtrim(Num::format($n, 2), '0'), '.');
@endphp
<x-layouts.panel :title="$title">
    <a href="{{ route('panel.shop_offers.index') }}" class="btn-link !px-0">← {{ __('shop_offer.title') }}</a>
    <h1 class="mt-2 mb-4 text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    @error('offer')<p class="mb-4 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
    @if ($limit !== null)<p class="mb-4 max-w-3xl rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('shop_offer.your_limit', ['max' => Display::digits(rtrim(rtrim(number_format($limit, 2, '.', ''), '0'), '.'))]) }}</p>@endif
    <form method="POST" action="{{ $offer->exists ? route('panel.shop_offers.update', $offer) : route('panel.shop_offers.store') }}" class="card grid max-w-3xl gap-4 sm:grid-cols-2" novalidate>
        @csrf
        @if ($offer->exists)@method('PUT')@endif
        <div class="sm:col-span-2"><x-form.text name="name" :label="__('shop_offer.fields.name')" :value="$offer->name" maxlength="100" :help="__('shop_offer.help.name')" required /></div>
        @if ($begun)
            <p class="text-sm text-gray-600 sm:col-span-2">{{ $offer->offLabel() }}. {{ __('shop_offer.help.begun') }}</p>
            <input type="hidden" name="kind" value="{{ $offer->kind }}"><input type="hidden" name="percent" value="{{ $plain($offer->percent_bp) }}"><input type="hidden" name="off" value="{{ $plain($offer->off_paisa) }}">
            <input type="hidden" name="scope" value="{{ $offer->scope }}"><input type="hidden" name="starts_on" value="{{ $offer->starts_on->format('Y-m-d') }}">
            @foreach ($picked as $id)<input type="hidden" name="listings[]" value="{{ $id }}">@endforeach
        @else
            <x-form.select name="kind" :label="__('shop_offer.fields.kind')" :value="$offer->kind" :options="__('shop_offer.kinds')" required />
            <div class="space-y-4">
                <x-form.number name="percent" :label="__('shop_offer.fields.percent')" :value="$plain($offer->percent_bp)" />
                <x-form.number name="off" :label="__('shop_offer.fields.off')" :value="$plain($offer->off_paisa)" :help="__('shop_offer.help.off')" />
            </div>
            <x-form.date name="starts_on" :label="__('shop_offer.fields.starts_on')" :value="$offer->starts_on?->format('Y-m-d')" required />
        @endif
        <x-form.date name="ends_on" :label="__('shop_offer.fields.ends_on')" :value="$offer->ends_on?->format('Y-m-d')" :help="__('shop_offer.help.ends_on')" required />
        @unless ($begun)
            @if ($campaigns->isNotEmpty())
                <div class="sm:col-span-2"><x-form.select name="shop_campaign_id" :label="__('shop_offer.fields.shop_campaign_id')" :value="$offer->shop_campaign_id" :help="__('shop_offer.help.fair')"
                    :options="$campaigns->mapWithKeys(fn ($c) => [(string) $c->id => $c->title().' ('.Display::date($c->starts_on).' – '.Display::date($c->ends_on).', '.__('shop_offer.least', ['min' => Display::number($c->min_percent)]).')'])->all()" /></div>
            @endif
            <div class="sm:col-span-2"><x-form.select name="scope" :label="__('shop_offer.fields.scope')" :value="$offer->scope" :options="__('shop_offer.scopes')" :help="__('shop_offer.help.scope')" required /></div>
            @if ($products === [])<p class="text-sm text-gray-600 sm:col-span-2">{{ __('shop_offer.no_listings') }}</p>@else<x-form.checkboxes name="listings" :label="__('shop_offer.fields.listings')" :options="$products" :value="$picked" />@endif
        @endunless
        <div class="sm:col-span-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button></div>
    </form>
</x-layouts.panel>
