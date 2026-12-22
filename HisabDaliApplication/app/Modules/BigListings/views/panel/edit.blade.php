{{-- M15.14 Change a vehicle or big machine, its photos, or delete a draft. Added by hand (batch 17). --}}
<x-layouts.panel :title="$listing->title()">
    <a href="{{ route('panel.big_listings.show', $listing) }}" class="btn-link !px-0 text-sm">← {{ $listing->title() }}</a>
    <h1 class="mt-1 mb-4 text-xl font-semibold">{{ __('ui.edit_item', ['item' => __('big_listings.singular')]) }}</h1>
    @if (! $listing->isLive())@include('listings::online_listings._missing')@endif
    <form method="POST" action="{{ route('panel.big_listings.update', $listing) }}" novalidate>
        @csrf
        @method('PUT')
        @include('big_listings::panel._form')
        <div class="mt-4 flex gap-2">
            <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
            <a href="{{ route('panel.big_listings.show', $listing) }}" class="btn-secondary">{{ __('ui.cancel') }}</a>
        </div>
    </form>
    @include('listings::online_listings._photos', ['onlineListing' => $listing, 'edit' => true])
    @if ($listing->first_live_at === null)
        @allowed('commerce.seller.listing.delete')
        <form method="POST" action="{{ route('panel.big_listings.destroy', $listing) }}" class="mt-4" onsubmit="return confirm(@js(__('ui.confirm_delete', ['item' => __('big_listings.singular')])))">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn-danger">{{ __('ui.delete') }}</button>
        </form>
        @endallowed
    @endif
</x-layouts.panel>
