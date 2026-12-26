{{-- M63.01, M63.02 The rules a phone shop sets for numbers and warranties. Needs $settings. Written by hand (batch 38). --}}
<x-layouts.panel :title="__('phone_goods.settings.title')">
    <a href="{{ route('panel.phone_goods.index') }}" class="btn-link !px-0">← {{ __('phone_goods.title') }}</a>
    <h1 class="mb-4 mt-1 text-xl font-semibold sm:text-2xl">{{ __('phone_goods.settings.title') }}</h1>
    <form method="POST" action="{{ route('panel.phone_goods.settings.save') }}" class="card max-w-2xl space-y-4" novalidate>
        @csrf
        @method('PUT')
        <div><x-form.checkbox name="ask_number" :label="__('phone_goods.settings.ask_number')" :checked="$settings['ask_number'] === 1" /><p class="help">{{ __('phone_goods.settings.ask_help') }}</p></div>
        <x-form.number name="center_days" :label="__('phone_goods.settings.center_days')" :value="$settings['center_days']" :decimals="0" :help="__('phone_goods.settings.center_help')" required />
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
