{{-- M15.10 Links to the pages for many online products, for the top of their list. Added by hand (batch 12). --}}
<div class="flex flex-wrap gap-2">
    @allowed('commerce.seller.listing.create')
    <a href="{{ route('panel.online_listings.bulk') }}" class="btn-secondary">@include('site.partials.icon', ['name' => 'plus', 'class' => 'h-4 w-4']) {{ __('listing_bulk.links.add') }}</a>
    @endallowed
    @allowed('commerce.seller.listing.update')
    <a href="{{ route('panel.online_listings.prices') }}" class="btn-secondary">@include('site.partials.icon', ['name' => 'tag', 'class' => 'h-4 w-4']) {{ __('listing_bulk.links.prices') }}</a>
    @endallowed
    @if (\App\Support\Access\Access::allowsAll(['commerce.seller.listing.create', 'core.security.import.create']))
    <a href="{{ route('panel.imports.create', ['kind' => 'listings']) }}" class="btn-secondary">@include('site.partials.icon', ['name' => 'download', 'class' => 'h-4 w-4']) {{ __('listing_bulk.links.import') }}</a>
    @endif
</div>
