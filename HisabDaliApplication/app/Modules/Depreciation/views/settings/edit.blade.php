{{-- M33.05 Month or year, the first year, the notice (/panel/depreciation/settings). Needs $settings, $years. Added by hand (batch 25). --}}
<x-layouts.panel :title="__('depreciation.settings.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('depreciation.settings.title') }}</h1>
    @include('depreciation::partials.nav', ['at' => 'settings'])
    <form method="POST" action="{{ route('panel.depreciation.settings.save') }}" class="card max-w-2xl space-y-4" novalidate>@csrf @method('PUT')
        <x-form.select name="period" :label="__('depreciation.fields.period')" :options="__('depreciation.periods')" :value="$settings['period']" :help="__('depreciation.settings.period_help')" required />
        <x-form.select name="start_on" :label="__('depreciation.fields.start_on')" :options="$years" :value="$settings['start_on']" :help="__('depreciation.settings.start_help')" required />
        <x-form.checkbox name="remind" :label="__('depreciation.fields.remind')" :checked="$settings['remind'] === 1" :help="__('depreciation.settings.remind_help')" />
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>
    <p class="mt-3 max-w-2xl text-xs text-gray-500">{{ __('depreciation.days_rule') }}</p>
</x-layouts.panel>
