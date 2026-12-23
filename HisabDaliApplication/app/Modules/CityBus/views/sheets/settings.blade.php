{{-- M40.03 How far back a sheet may be written, and the morning notice. Needs $settings. Added by hand (batch 26). --}}
<x-layouts.panel :title="__('city_bus.nav.settings')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('city_bus.title') }}: {{ __('city_bus.nav.settings') }}</h1>
    @include('city_bus::partials.nav', ['at' => 'settings'])
    <form method="POST" action="{{ route('panel.bus_sheets.settings.save') }}" class="card max-w-2xl space-y-4" novalidate>@csrf @method('PUT')
        <x-form.number name="back_days" :label="__('city_bus.fields.back_days')" :decimals="0" :value="$settings['back_days']" required />
        <x-form.select name="notice" :label="__('city_bus.fields.notice')" :options="['1' => __('city_bus.on'), '0' => __('city_bus.off')]" :value="$settings['notice']" required :help="__('city_bus.help.settings')" />
        <x-form.number name="notice_hour" :label="__('city_bus.fields.notice_hour')" :decimals="0" :value="$settings['notice_hour']" required />
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
