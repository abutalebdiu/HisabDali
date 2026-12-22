{{--
    M15.10 Above the list of online products: switch the ticked ones on or
    off together. The list holds a checkbox per product:
    <input type="checkbox" name="ids[]" value="{id}" form="bulk-form">.
    Also shows the refusals of the last step. Added by hand (batch 12).
--}}
@include('listings::bulk._result')
@allowed('commerce.seller.listing.update')
<form id="bulk-form" method="POST" action="{{ route('panel.online_listings.bulk_state') }}" class="card !p-3 mb-3 flex flex-wrap items-center gap-x-4 gap-y-2">
    @csrf
    <label class="inline-flex items-center gap-2 text-sm"><input type="checkbox" data-bulk-all> {{ __('listing_bulk.tick_all') }}</label>
    <span class="text-sm text-gray-500" data-bulk-count hidden></span>
    <span class="flex flex-wrap gap-2 sm:ml-auto">
        <button type="submit" name="action" value="live" class="btn-primary" data-bulk-button>{{ __('listing_bulk.state.live') }}</button>
        <button type="submit" name="action" value="pause" class="btn-secondary" data-bulk-button>{{ __('listing_bulk.state.pause') }}</button>
    </span>
    @error('ids')<p class="error w-full">{{ $message }}</p>@enderror
</form>
@include('listings::bulk._tick', ['form' => 'bulk-form', 'field' => 'ids[]'])
@endallowed
