{{-- M15.14 The admin's pages of vehicles and big machines in one row of tabs. @include('big_listings::partials.admin_nav', ['active' => 'fees']) Added by hand (batch 17). --}}
<nav class="flex gap-1 overflow-x-auto mb-4 -mx-1 px-1" aria-label="{{ __('big_listings.nav.label') }}">
    @foreach (['fees' => 'admin.big_listing_fees.index', 'kinds' => 'admin.big_kinds.index', 'brands' => 'admin.big_brands.index', 'settings' => 'admin.big_listings.settings'] as $key => $name)
        <a href="{{ route($name) }}"
           @class(['whitespace-nowrap rounded-lg px-3 py-1.5 text-sm', 'bg-indigo-50 text-indigo-700 font-medium' => $active === $key, 'text-gray-600 hover:bg-gray-100' => $active !== $key])
           @if ($active === $key) aria-current="page" @endif>{{ __('big_listings.nav.'.$key) }}</a>
    @endforeach
</nav>
