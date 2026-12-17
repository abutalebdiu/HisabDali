{{--
    M13.18 VAT settings, owner only: VAT on or off, BIN, registration
    type, prices with or without VAT, VAT on purchases, default rate and
    the tax invoice signer. Written by hand (a settings page, not a CRUD).
--}}
<x-layouts.panel :title="__('vat.settings.title')">
    <h1 class="text-xl sm:text-2xl font-semibold mb-3">{{ __('vat.settings.title') }}</h1>

    @include('vat::partials.nav')

    <p class="help max-w-2xl mb-3">{{ __('vat.own_use_notice') }}</p>

    <form method="POST" action="{{ route('panel.vat.settings_update') }}" class="space-y-4 max-w-2xl" novalidate>
        @csrf
        @method('PUT')

        <section class="card space-y-3">
            <h2 class="font-semibold">{{ __('vat.settings.registration_title') }}</h2>
            <x-form.select name="registration" :label="__('vat.settings.registration')" :options="$registrations" :value="$own['registration']" :help="__('vat.settings.registration_help')" required />
            <x-form.text name="bin" :label="__('vat.settings.bin')" :value="old('bin', $bin)" maxlength="20" inputmode="numeric" :help="__('vat.settings.bin_help')" />
            <x-form.checkbox name="enabled" :label="__('vat.settings.enabled')" :checked="old('enabled', $own['enabled'])" />
            <p class="help">{{ __('vat.settings.enabled_help') }}</p>
        </section>

        <section class="card space-y-3">
            <h2 class="font-semibold">{{ __('vat.settings.how_title') }}</h2>
            <x-form.checkbox name="prices_include_vat" :label="__('vat.settings.prices_include_vat')" :checked="old('prices_include_vat', $own['prices_include_vat'])" />
            <p class="help">{{ __('vat.settings.prices_include_vat_help') }}</p>
            <x-form.checkbox name="purchase_vat" :label="__('vat.settings.purchase_vat')" :checked="old('purchase_vat', $own['purchase_vat'])" />
            <p class="help">{{ __('vat.settings.purchase_vat_help') }}</p>
            <x-form.select name="default_rate_id" :label="__('vat.settings.default_rate')" :options="$rates" :value="$own['default_rate_id']" :help="__('vat.settings.default_rate_help')" />
        </section>

        <section class="card space-y-3">
            <h2 class="font-semibold">{{ __('vat.settings.signer_title_heading') }}</h2>
            <x-form.text name="signer_name" :label="__('vat.settings.signer_name')" :value="old('signer_name', $own['signer_name'])" maxlength="80" />
            <x-form.text name="signer_title" :label="__('vat.settings.signer_title')" :value="old('signer_title', $own['signer_title'])" maxlength="80" />
        </section>

        <div class="flex gap-2">
            <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
            <a href="{{ route('panel.vat.summary') }}" class="btn-link">{{ __('ui.cancel') }}</a>
        </div>
    </form>
</x-layouts.panel>
