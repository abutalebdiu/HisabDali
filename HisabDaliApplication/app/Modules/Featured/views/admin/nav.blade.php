{{-- M21.03 The admin's pages of products in front in one row of tabs. @include('featured::admin.nav', ['active' => 'list']) Added by hand (batch 18). --}}
<nav class="mb-4 -mx-1 flex gap-1 overflow-x-auto px-1" aria-label="{{ __('featured.admin.title') }}">
    @foreach (['list' => 'admin.featured.index', 'create' => 'admin.featured.create', 'settings' => 'admin.featured.settings'] as $key => $name)
        @continue($key === 'create' && ! App\Support\Access\Access::allows('admin.featured.update'))
        <a href="{{ route($name) }}" @class(['whitespace-nowrap rounded-lg px-3 py-1.5 text-sm', 'bg-indigo-50 text-indigo-700 font-medium' => $active === $key, 'text-gray-600 hover:bg-gray-100' => $active !== $key]) @if ($active === $key) aria-current="page" @endif>{{ __('featured.nav.'.$key) }}</a>
    @endforeach
</nav>
