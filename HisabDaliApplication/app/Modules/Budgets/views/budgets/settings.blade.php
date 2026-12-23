{{-- M23.07 When to be warned (/panel/budgets/settings). Needs $settings. Added by hand (batch 23). --}}
<x-layouts.panel :title="__('budgets.settings.title')">
    <a href="{{ route('panel.budgets.index') }}" class="btn-link !px-0 text-sm">← {{ __('budgets.title') }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ __('budgets.settings.title') }}</h1>
    <p class="mb-3 max-w-2xl text-sm text-gray-600">{{ __('budgets.settings.intro') }}</p>
    <form method="POST" action="{{ route('panel.budgets.settings.save') }}" class="card max-w-2xl space-y-4" novalidate>
        @csrf @method('PUT')
        <x-form.checkbox name="notice" :label="__('budgets.settings.fields.notice')" :checked="(bool) $settings['notice']" />
        <div class="grid gap-4 sm:grid-cols-2">
            <x-form.number name="first" :label="__('budgets.settings.fields.first')" :value="$settings['first']" :decimals="0" required />
            <x-form.number name="second" :label="__('budgets.settings.fields.second')" :value="$settings['second']" :decimals="0" required />
        </div>
        <p class="text-sm text-gray-600">{{ __('budgets.settings.who') }}</p>
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
