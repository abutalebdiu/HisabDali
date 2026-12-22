{{-- M21 The pages of offers and coupons for the admin. Needs $here (all, fairs, own, settings). Added by hand (batch 18). --}}
<nav class="mb-4 flex flex-wrap gap-2" aria-label="{{ __('shop_offer.admin.title') }}">
    @foreach (['all' => 'admin.promotions.index', 'fairs' => 'admin.shop_campaigns.index', 'own' => 'admin.coupons.index', 'settings' => 'admin.promotions.settings'] as $key => $route)
        <a href="{{ route($route) }}" @if ($here === $key) aria-current="page" @endif
           @class(['rounded-full px-3 py-1.5 text-sm ring-1 ring-inset', 'bg-indigo-600 text-white ring-indigo-600' => $here === $key, 'bg-white text-gray-700 ring-gray-300 hover:bg-gray-50' => $here !== $key])>{{ __('shop_offer.admin.tabs.'.$key) }}</a>
    @endforeach
</nav>
