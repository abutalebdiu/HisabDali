{{--
    M82.05 VAT and service charge (/panel/rest_settings). Radios, so an answer
    that is not given stays visibly open. Everything is on the page; the script
    only hides what does not belong to the choice. Needs $own, $vat, $fixed,
    $percent. Added by hand (batch 46).
--}}
@php
    $vatOn = old('vat', $vat['on'] ? 'yes' : ($own['asked'] ? 'no' : ''));
    $inside = old('inside', $vat['on'] ? ($vat['inside'] ? 'yes' : 'no') : '');
    $kind = old('service_kind', $own['asked'] || $own['service_kind'] !== 'none' ? $own['service_kind'] : '');
    $onService = old('service_vat', $own['service_vat'] === null ? '' : ($own['service_vat'] ? 'yes' : 'no'));
    $registered = session()->hasOldInput() ? (bool) old('registered') : $vat['registered'];
@endphp
<x-layouts.panel :title="__('rest_settings.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('rest_settings.title') }}</h1>
    <p class="mb-4 max-w-2xl text-sm text-gray-600">{{ __('rest_settings.lead') }}</p>

    <form method="POST" action="{{ route('panel.rest_settings.update') }}" class="max-w-2xl space-y-4" novalidate data-rest-settings>
        @csrf @method('PUT')

        <section class="card space-y-3">
            <h2 class="font-semibold">{{ __('rest_settings.vat_title') }}</h2>
            @include('rest_settings::choice', ['name' => 'vat', 'legend' => __('rest_settings.vat_question'), 'picked' => $vatOn, 'options' => ['no' => __('rest_settings.no'), 'yes' => __('rest_settings.yes')], 'help' => __('rest_settings.vat_help')])
            <div class="space-y-3 border-t border-gray-100 pt-3" data-when="vat=yes">
                <x-form.number name="percent" :label="__('rest_settings.percent')" :value="$vat['percent']" maxlength="6" />
                @include('rest_settings::choice', ['name' => 'inside', 'legend' => __('rest_settings.inside_question'), 'picked' => $inside, 'options' => ['no' => __('rest_settings.inside_no'), 'yes' => __('rest_settings.inside_yes')]])
                <x-form.checkbox name="registered" :label="__('rest_settings.registered')" :checked="$registered" />
                <x-form.text name="bin" :label="__('vat.settings.bin')" :value="$vat['bin']" maxlength="20" inputmode="numeric" :help="__('vat.settings.bin_help')" />
            </div>
            <p class="help">{{ __('rest_settings.vat_common') }} @allowed('core.business.settings.update')<a href="{{ route('panel.vat.settings') }}" class="underline">{{ __('rest_settings.vat_page') }}</a>@endallowed</p>
        </section>

        <section class="card space-y-3">
            <h2 class="font-semibold">{{ __('rest_settings.service_title') }}</h2>
            @include('rest_settings::choice', ['name' => 'service_kind', 'legend' => null, 'picked' => $kind, 'options' => collect(__('rest_settings.kinds'))->map(fn ($w, $k) => $w.' · '.__('rest_settings.kinds_help.'.$k))->all()])
            <div data-when="service_kind=fixed"><x-form.number name="service_fixed" :label="__('rest_settings.service_fixed')" :value="$fixed" maxlength="12" :help="__('rest_settings.service_split')" /></div>
            <div data-when="service_kind=percent"><x-form.number name="service_percent" :label="__('rest_settings.service_percent')" :value="$percent" maxlength="6" /></div>
            <div data-when="service_kind=fixed|percent"><x-form.checkboxes name="service_on" :label="__('rest_settings.service_on')" :options="__('rest_settings.orders')" :value="$own['service_on']" /></div>
            <div class="border-t border-gray-100 pt-3" data-when="service_kind=fixed|percent;vat=yes">
                @include('rest_settings::choice', ['name' => 'service_vat', 'legend' => __('rest_settings.service_vat_question'), 'picked' => $onService, 'options' => ['yes' => __('rest_settings.service_vat_yes'), 'no' => __('rest_settings.service_vat_no')], 'help' => __('rest_settings.service_vat_help')])
            </div>
        </section>

        <p class="help">{{ __('rest_settings.from_now') }}</p>
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>

    <script>
        (() => {
            const form = document.querySelector('[data-rest-settings]');
            const show = () => form.querySelectorAll('[data-when]').forEach((box) => {
                box.hidden = !box.dataset.when.split(';').every((rule) => {
                    const [name, values] = rule.split('=');
                    return values.split('|').includes(form.querySelector(`[name="${name}"]:checked`)?.value ?? '');
                });
            });
            form.addEventListener('change', show);
            show();
        })();
    </script>
</x-layouts.panel>
