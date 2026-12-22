{{-- M80 The admin's pages of personal ads in one row of tabs. @include('classifieds::partials.admin_nav', ['active' => 'ads']) Added by hand (batch 19). --}}
<nav class="flex gap-1 overflow-x-auto mb-4 -mx-1 px-1" aria-label="{{ __('classifieds.nav.label') }}">
    @foreach (['ads' => 'admin.ads.index', 'categories' => 'admin.ad_categories.index', 'fields' => 'admin.ad_fields.index', 'conditions' => 'admin.ad_condition_sets.index', 'brands' => 'admin.ad_brands.index', 'models' => 'admin.ad_models.index', 'settings' => 'admin.ads.settings'] as $key => $name)
        <a href="{{ route($name) }}"
           @class(['whitespace-nowrap rounded-lg px-3 py-1.5 text-sm', 'bg-indigo-50 text-indigo-700 font-medium' => $active === $key, 'text-gray-600 hover:bg-gray-100' => $active !== $key])
           @if ($active === $key) aria-current="page" @endif>{{ __('classifieds.nav.'.$key) }}</a>
    @endforeach
</nav>
