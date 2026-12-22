{{-- Front page of the shop: products the admin picked (M24.06). Added by hand (batch 15). --}}
@if ($picked['products'] !== [])
    @include('site.partials.product-row', ['title' => __('home_content.picked_title'), 'products' => $picked['products'], 'href' => route('shop.products')])
@endif
