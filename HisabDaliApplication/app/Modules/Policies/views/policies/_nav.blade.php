{{-- M24.04 "নীতিমালা ও সাহায্য": the two tabs, policies and help articles (Added by hand). Needs $current ('policies' or 'help'). --}}
<nav class="flex gap-1 border-b border-gray-200 mb-4" aria-label="{{ __('policies.menu') }}">
    @foreach (['policies' => 'admin.policies.index', 'help' => 'admin.help_articles.index'] as $tab => $route)
        <a href="{{ route($route) }}" @class(['-mb-px border-b-2 px-3 py-2 text-sm font-medium', 'border-indigo-600 text-indigo-700' => $current === $tab, 'border-transparent text-gray-600 hover:text-gray-900' => $current !== $tab])>{{ __('policies.nav.'.$tab) }}</a>
    @endforeach
</nav>
