{{--
    M15.09 On the product list and the product page: the state of the
    listing the product is on, with a link, or the button that puts it
    online. Needs: $online (ItemListings), $item. Added by hand (batch 12).
--}}
@php $onlineListing = $online->listing($item); @endphp
@if ($onlineListing !== null)
    @php
        $onlineText = __('listing_bulk.item.state', ['state' => $onlineListing->holdLabel() ?? $onlineListing->statusLabel()]);
        $onlineClass = 'inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs '.($onlineListing->isOnSale() ? 'bg-emerald-50 text-emerald-700' : 'bg-gray-100 text-gray-700');
    @endphp
    @if ($online->mayView())
        <a href="{{ route('panel.online_listings.show', $onlineListing) }}" class="{{ $onlineClass }} hover:underline">@include('site.partials.icon', ['name' => 'shop', 'class' => 'h-3.5 w-3.5']) {{ $onlineText }}</a>
    @else
        <span class="{{ $onlineClass }}">@include('site.partials.icon', ['name' => 'shop', 'class' => 'h-3.5 w-3.5']) {{ $onlineText }}</span>
    @endif
@elseif ($online->offers($item))
    <form method="POST" action="{{ route('panel.online_listings.quick') }}">
        @csrf
        <input type="hidden" name="item_id" value="{{ $item->id }}">
        <button type="submit" class="btn-secondary !px-3 !py-1.5 text-sm" aria-label="{{ __('listing_bulk.item.put_name', ['name' => $item->name]) }}">@include('site.partials.icon', ['name' => 'shop', 'class' => 'h-4 w-4']) {{ __('listing_bulk.item.put') }}</button>
    </form>
@endif
