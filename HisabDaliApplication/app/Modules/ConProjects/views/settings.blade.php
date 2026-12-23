{{-- M45 Rules of a contractor (/panel/con_projects/settings): the projects here, and a form of each other part of M45 (its partials.settings, which brings its own form and asks its own permission). Needs $settings. Added by hand (batch 28). --}}
<x-layouts.panel :title="__('con_projects.settings.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('con_projects.settings.title') }}</h1><p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('con_projects.settings.intro') }}</p>
    @include('con_projects::partials.nav', ['at' => 'settings'])
    <div class="max-w-3xl space-y-4">
        <form method="POST" action="{{ route('panel.con_projects.settings.save') }}" class="card space-y-4" novalidate>@csrf @method('PUT')
            <h2 class="font-semibold">{{ __('con_projects.settings.sites') }}</h2>
            <x-form.checkbox name="own_sites" :label="__('con_projects.settings.own_sites')" :checked="$settings['own_sites']" :help="__('con_projects.settings.own_sites_help')" />
            <div class="max-w-sm"><x-form.number name="progress_warn" :decimals="0" :label="__('con_projects.settings.progress_warn')" :value="$settings['progress_warn']" :help="__('con_projects.settings.progress_warn_help')" required /></div>
            <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
        </form>
        @foreach (['con_materials', 'con_labour', 'con_bills', 'con_costs'] as $part)@includeIf($part.'::partials.settings', ['settings' => $settings])@endforeach
    </div>
</x-layouts.panel>
