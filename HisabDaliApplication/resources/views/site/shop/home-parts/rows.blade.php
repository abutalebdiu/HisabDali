{{-- Front page of the shop: a row for each big category. Moved out of the page so that the admin can put it elsewhere or leave it out (M24.06, batch 15). --}}
@php use App\Support\Site\SampleCatalog as C; @endphp
    @foreach ($rows as $row)
        @include('site.partials.product-row', ['title' => C::t($row['category']), 'icon' => $row['category']['icon'], 'products' => $row['products'], 'href' => route('shop.products', ['category' => $row['category']['slug']])])
    @endforeach
