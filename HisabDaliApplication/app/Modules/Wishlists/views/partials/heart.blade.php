{{-- M16.04 The heart in the corner of a product's card: save or take off. Needs $slug; the card must be "relative". Added by hand (batch 17). --}}
@php $isSaved = App\Modules\Wishlists\Support\Wishlist::has($slug); @endphp
<form method="POST" action="{{ route('shop.wishlist.toggle') }}" class="absolute right-2 top-2">
    @csrf
    <input type="hidden" value="{{ $slug }}" name="slug">
    <button type="submit" aria-pressed="{{ $isSaved ? 'true' : 'false' }}" aria-label="{{ __('account.wishlist.'.($isSaved ? 'saved' : 'save')) }}" title="{{ __('account.wishlist.'.($isSaved ? 'saved' : 'save')) }}"
            @class(['grid h-9 w-9 place-items-center rounded-full border bg-white/90 shadow-sm', 'border-rose-300 text-rose-600 [&_svg]:fill-rose-500' => $isSaved, 'border-gray-200 text-gray-500 hover:text-rose-600' => ! $isSaved])>@include('site.partials.icon', ['name' => 'heart', 'class' => 'h-5 w-5'])</button>
</form>
