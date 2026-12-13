{{-- Save / unsave a product (M16.04). @include('site.partials.wishlist-button', ['slug' => $product['slug']]) --}}
@php $isSaved = in_array($slug, session('shop.wishlist', []), true); @endphp
<form method="POST" action="{{ route('shop.wishlist.toggle') }}" class="{{ $class ?? 'mt-3' }}">
    @csrf
    <input type="hidden" name="slug" value="{{ $slug }}">
    <button type="submit" aria-pressed="{{ $isSaved ? 'true' : 'false' }}" @class(['flex h-11 w-full items-center justify-center gap-2 rounded-lg border text-sm font-medium', 'border-rose-300 bg-rose-50 text-rose-700' => $isSaved, 'border-gray-300 bg-white text-gray-700 hover:border-rose-300 hover:text-rose-700' => ! $isSaved])>
        <span @class(['text-rose-500' => $isSaved])>@include('site.partials.icon', ['name' => 'heart', 'class' => 'h-5 w-5'])</span>
        {{ $isSaved ? __('account.wishlist.saved') : __('account.wishlist.save') }}
    </button>
</form>
