{{-- M18.02, M18.09, M18.12 Commission settings (platform admin). Added by hand (batch 14): a settings page like the fee's, not a CRUD. --}}
@php
    use App\Support\Display;

    $default = fn (string $key) => __('commission_settings.default', ['value' => Display::number((string) $defaults[$key])]);
@endphp
<x-layouts.admin :title="__('commission_settings.title')">
    @include('commission::partials.nav', ['active' => 'settings'])
    <h1 class="text-xl sm:text-2xl font-semibold text-gray-900">{{ __('commission_settings.title') }}</h1>
    <p class="mt-2 mb-4 max-w-3xl text-sm leading-relaxed text-gray-600">{{ __('commission_settings.intro') }}</p>

    <p @class(['mb-4 rounded-lg px-4 py-3 text-sm', 'bg-emerald-50 text-emerald-900' => $settings['enabled'], 'bg-gray-50 text-gray-700' => ! $settings['enabled']])>{{ __('commission_settings.now') }}: <b>{{ __($settings['enabled'] ? 'commission_settings.on' : 'commission_settings.off') }}</b></p>
    @if ($settings['enabled'] && ! $hasRule)
        <p class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('commission_settings.no_rule') }} <a href="{{ route('admin.commission_rules.index') }}" class="underline">{{ __('commission_settings.to_rules') }}</a></p>
    @endif

    <form method="POST" action="{{ route('admin.commission_settings.update') }}" class="space-y-6" novalidate>
        @csrf
        @method('PUT')

        <section class="card">
            <h2 class="font-semibold text-gray-900">{{ __('commission_settings.groups.switch') }}</h2>
            <label class="mt-4 flex items-start">
                <input type="checkbox" name="enabled" value="1" @checked(old('change_reason') === null ? $settings['enabled'] : old('enabled')) class="mr-3 mt-1 h-4 w-4 rounded border-gray-300 text-indigo-600">
                <span class="min-w-0 flex-1"><span class="block text-sm font-medium text-gray-900">{{ __('commission_settings.fields.enabled') }}</span><span class="help block">{{ __('commission_settings.help.enabled') }}</span></span>
            </label>
        </section>

        <section class="card">
            <h2 class="font-semibold text-gray-900">{{ __('commission_settings.groups.limit') }}</h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                @foreach (['due_limit', 'warn_percent', 'limit_days', 'pay_days'] as $key)
                    <x-form.number :name="$key" :label="__('commission_settings.fields.'.$key)" :value="$settings[$key]" :decimals="0" required :help="__('commission_settings.help.'.$key).' '.$default($key)" />
                @endforeach
            </div>
        </section>

        <section class="card">
            <h2 class="font-semibold text-gray-900">{{ __('commission_settings.groups.tax') }}</h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                @foreach (['vat_percent', 'tax_percent'] as $key)
                    <x-form.number :name="$key" :label="__('commission_settings.fields.'.$key)" :value="$settings[$key]" :decimals="2" required :help="__('commission_settings.help.'.$key).' '.$default($key)" />
                @endforeach
            </div>
        </section>

        <section class="card">
            <h2 class="font-semibold text-gray-900">{{ __('commission_settings.groups.reason') }}</h2>
            <div class="mt-4">
                <x-form.textarea name="change_reason" :label="__('commission_settings.fields.change_reason')" :help="__('commission_settings.help.change_reason')" maxlength="200" rows="2" required />
            </div>
        </section>

        @allowed('admin.commission.update')
        <button type="submit" class="btn-primary h-11 px-6 !bg-indigo-600 hover:!bg-indigo-700">{{ __('commission_settings.save') }}</button>
        @endallowed
    </form>
</x-layouts.admin>
