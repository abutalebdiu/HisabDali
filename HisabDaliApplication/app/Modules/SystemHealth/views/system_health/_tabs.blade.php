{{--
    M26.02 / M26.03 PG-D23 tabs, shared by the status, alerts, backup and restore-test pages. Added by hand.
    Each tab shows only with its permission (HealthAdminKeys). $current: status, alerts, backup, uptime or pilot.
--}}
@php
    use App\Modules\SystemHealth\Support\HealthAdminKeys as K;
    $tabs = array_filter([
        'status' => \App\Support\Access\Access::allows(K::MONITORING_VIEW) ? route('admin.system_health.index') : null,
        'alerts' => \App\Support\Access\Access::allows(K::MONITORING_VIEW) ? route('admin.system_alerts.index') : null,
        'backup' => \App\Support\Access\Access::allows(K::BACKUP_VIEW) ? route('admin.backup_runs.index') : null,
        'uptime' => \App\Support\Access\Access::allows(K::MONITORING_VIEW) ? route('admin.system_health.index', ['tab' => 'uptime']) : null,
        'pilot' => \App\Support\Access\Access::allows(K::MONITORING_VIEW) ? route('admin.system_health.index', ['tab' => 'pilot']) : null,
    ]);
@endphp

<div class="flex flex-wrap items-start justify-between gap-3 mb-1">
    <div>
        <h1 class="text-xl sm:text-2xl font-semibold">{{ __('system_health.title') }}</h1>
        <p class="text-sm text-gray-600 mt-0.5 max-w-2xl">{{ __('system_health.intro') }}</p>
    </div>
    @allowed(K::MONITORING_VIEW)
    <a href="{{ route('admin.system_health.settings') }}" class="btn-secondary">@include('site.partials.icon', ['name' => 'cog', 'class' => 'h-4 w-4']) {{ __('system_health.settings.title') }}</a>
    @endallowed
</div>

<nav class="flex gap-2 overflow-x-auto pb-1 my-4" aria-label="{{ __('system_health.title') }}">
    @foreach ($tabs as $key => $url)
        <a href="{{ $url }}" @if ($current === $key) aria-current="page" @endif
           @class(['whitespace-nowrap rounded-full px-3 py-1.5 text-sm ring-1 ring-inset', 'bg-indigo-600 text-white ring-indigo-600' => $current === $key, 'bg-white text-gray-700 ring-gray-200 hover:bg-gray-50' => $current !== $key])>
            {{ __('system_health.tabs.'.$key) }}
        </a>
    @endforeach
</nav>
