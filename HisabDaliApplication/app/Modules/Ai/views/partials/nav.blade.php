{{--
    M36 The AI admin pages' tabs (PG-D18): usage, calls, limits, prompts,
    settings. Added by hand. $current is the route name prefix of this page.
--}}
@php
    $tabs = [
        'ai_usage' => 'admin.ai_usage.index',
        'ai_calls' => 'admin.ai_calls.index',
        'ai_limits' => 'admin.ai_limits.index',
        'ai_prompts' => 'admin.ai_prompts.index',
        'ai_settings' => 'admin.ai_settings.edit',
    ];
@endphp
<nav class="mb-4 -mx-1 flex gap-1 overflow-x-auto text-sm" aria-label="{{ __('ai_settings.nav_label') }}">
    @foreach ($tabs as $tab => $route)
        <a href="{{ route($route) }}" @if ($current === $tab) aria-current="page" @endif
           @class(['whitespace-nowrap rounded-full px-3 py-1 ring-1 ring-inset', 'bg-indigo-600 text-white ring-indigo-600' => $current === $tab, 'bg-white text-gray-700 ring-gray-200 hover:bg-gray-50' => $current !== $tab])>
            {{ __('ai_settings.tabs.'.$tab) }}
        </a>
    @endforeach
</nav>
