{{-- M80.12 Packages and their orders, under the tabs of the ads. Needs $active (packages, orders). Added by hand (batch 22). --}}
@include('classifieds::partials.admin_nav', ['active' => 'packages'])
<nav class="mb-4 flex flex-wrap gap-2 text-sm" aria-label="{{ __('ad_packages.title') }}">
    @foreach (['packages' => 'admin.ad_packages.index', 'orders' => 'admin.ad_package_orders.index'] as $key => $name)
        <a href="{{ route($name) }}" @if ($active === $key) aria-current="page" @endif @class(['rounded-full px-3 py-1.5 ring-1 ring-inset', 'bg-indigo-600 text-white ring-indigo-600' => $active === $key, 'bg-white text-gray-700 ring-gray-300 hover:bg-gray-50' => $active !== $key])>{{ __('ad_package.admin.nav.'.$key) }}</a>
    @endforeach
</nav>
