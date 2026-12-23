{{-- M81 The admin's pages of services in one row of tabs. @include('service_catalog::partials.admin_nav', ['active' => 'services']) Added by hand (batch 22). --}}
<nav class="mb-4 -mx-1 flex gap-1 overflow-x-auto px-1" aria-label="{{ __('service_catalog.nav.label') }}">
    @foreach (['services' => 'admin.service_items.index', 'kinds' => 'admin.service_categories.index', 'areas' => 'admin.service_closed_areas.index', 'providers' => 'admin.service_providers.index', 'settings' => 'admin.services.settings'] as $key => $name)
        @continue ($key === 'providers' && (! \Illuminate\Support\Facades\Route::has($name) || ! \App\Support\Access\Access::allows('admin.service_provider.view')))
        @continue ($key !== 'providers' && ! \App\Support\Access\Access::allows('admin.service.view'))
        <a href="{{ route($name) }}" @if ($active === $key) aria-current="page" @endif
           @class(['whitespace-nowrap rounded-lg px-3 py-1.5 text-sm', 'bg-indigo-50 font-medium text-indigo-700' => $active === $key, 'text-gray-600 hover:bg-gray-100' => $active !== $key])>{{ __('service_catalog.nav.'.$key) }}</a>
    @endforeach
</nav>
