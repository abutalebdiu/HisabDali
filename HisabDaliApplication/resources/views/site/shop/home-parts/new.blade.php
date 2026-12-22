{{-- Front page of the shop: new products. Moved out of the page so that the admin can put it elsewhere or leave it out (M24.06, batch 15). --}}
    @if ($new !== [])
        @include('site.partials.product-row', ['title' => __('storefront.home.new'), 'text' => __('storefront.home.new_text'), 'products' => $new, 'href' => route('shop.products', ['sort' => 'new'])])
    @endif
