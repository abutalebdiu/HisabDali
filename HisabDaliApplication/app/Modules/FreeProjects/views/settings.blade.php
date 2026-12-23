{{-- M47 Rules of a freelancer (/panel/free_projects/settings): projects and hours here, and a form of each other part of M47 (its partials.settings, which brings its own form and asks its own permission). Needs $settings. Added by hand (batch 29). --}}
<x-layouts.panel :title="__('free_projects.settings.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('free_projects.settings.title') }}</h1><p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('free_projects.settings.intro') }}</p>
    @include('free_projects::partials.nav', ['at' => 'settings'])
    <div class="max-w-3xl space-y-4">
        <form method="POST" action="{{ route('panel.free_projects.settings.save') }}" class="card space-y-4" novalidate>@csrf @method('PUT')
            <h2 class="font-semibold">{{ __('free_projects.settings.projects') }}</h2>
            <x-form.checkbox name="own_projects" :label="__('free_projects.settings.own_projects')" :checked="$settings['own_projects']" :help="__('free_projects.settings.own_projects_help')" />
            <x-form.checkbox name="approve_first" :label="__('free_projects.settings.approve_first')" :checked="$settings['approve_first']" :help="__('free_projects.settings.approve_first_help')" />
            <div class="max-w-sm"><x-form.select name="round_minutes" :label="__('free_projects.settings.round_minutes')" :options="__('free_projects.settings.round')" :value="(string) $settings['round_minutes']" :help="__('free_projects.settings.round_help')" required /></div>
            <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
        </form>
        @if (Route::has('panel.free_invoices.settings'))@allowed('service.freelance.money.manage')<p><a href="{{ route('panel.free_invoices.settings') }}" class="btn-secondary">{{ __('free_projects.settings.invoices') }}</a></p>@endallowed @endif
        @foreach (['free_money', 'free_team', 'free_renewals'] as $part)@includeIf($part.'::partials.settings', ['settings' => $settings])@endforeach
    </div>
</x-layouts.panel>
