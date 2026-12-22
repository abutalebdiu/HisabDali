{{-- M16.04 On the seller's page of an online product: how many people saved it, never who. Needs $listing. Added by hand (batch 17). --}}
@php $savedBy = App\Modules\Wishlists\Support\Wishlist::countOf($listing); @endphp
@if ($savedBy > 0)<p class="mt-2 text-sm text-gray-600"><span aria-hidden="true" class="text-rose-500">♥</span> {{ __('wishlist.saved_by', ['count' => App\Support\Display::number($savedBy)]) }}</p>@endif
