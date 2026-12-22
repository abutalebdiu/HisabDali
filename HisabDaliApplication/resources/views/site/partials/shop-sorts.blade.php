{{-- The orders of a product list (M16.02), "কাছেরগুলো আগে" among them when the buyer's district is known. Needs $filters, $route, $extra. Added by hand (batch 13). --}}
@php use App\Support\Site\ShopCatalog; @endphp
<div class="flex items-center gap-2 overflow-x-auto text-sm">
    <span class="shrink-0 text-gray-500">{{ __('site.shop.sort') }}:</span>
    @foreach (ShopCatalog::sorts($filters->district) as $key)
        <a href="{{ route($route, $extra + $filters->query(['sort' => $key])) }}" @if ($filters->sort === $key) aria-current="true" @endif @class(['whitespace-nowrap rounded-full px-3 py-1', 'bg-gray-900 text-white' => $filters->sort === $key, 'bg-white text-gray-700 ring-1 ring-gray-200 hover:bg-gray-100' => $filters->sort !== $key])>{{ $key === 'near' ? __('storefront.filter.near') : __('site.shop.sorts.'.$key) }}</a>
    @endforeach
</div>
