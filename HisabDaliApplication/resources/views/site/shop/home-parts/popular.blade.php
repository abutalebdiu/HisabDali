{{-- Front page of the shop: popular products. Moved out of the page so that the admin can put it elsewhere or leave it out (M24.06, batch 15). --}}
    @if ($popular !== [])
        @include('site.partials.product-row', ['title' => __('site.shop.featured'), 'products' => $popular, 'href' => route('shop.products')])
    @endif
