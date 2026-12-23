{{-- M27.03 Pages of the farm knowledge for the admin. Needs $active: list, reports or settings. Added by hand (batch 25). --}}
<nav class="mb-4 flex flex-wrap gap-2 text-sm" aria-label="{{ __('farm_knowledge.admin.title') }}">
    @foreach (['list' => 'index', 'reports' => 'reports', 'settings' => 'settings'] as $key => $route)
        <a href="{{ route('admin.farm_knowledge.'.$route) }}" @if ($active === $key) aria-current="page" @endif @class(['rounded-lg px-3 py-1.5', 'bg-indigo-50 font-semibold text-indigo-800' => $active === $key, 'text-gray-600 hover:bg-gray-100' => $active !== $key])>{{ __('farm_knowledge.admin.nav_'.$key) }}</a>
    @endforeach
</nav>
