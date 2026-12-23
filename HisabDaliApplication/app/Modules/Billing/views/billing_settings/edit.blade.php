{{--
    M32.09 Fee system settings (platform admin), /admin/billing/settings.
    Added by hand (a settings page like admin.settings.shop, not a generated
    CRUD): what runs now, the on/off switch with the confirm words, trial and
    grace days, invoice mode, always-free modules, when the owner is reminded
    (batch 11), and the reason for the change. Batch 10: plan names and prices
    moved to the plans page (M32.01); VAT and the invoice's sender are here.
--}}
@php
    use App\Modules\Billing\Support\BillingAdminKeys;
    use App\Modules\Billing\Support\BillingSettings;
    use App\Modules\Billing\Support\FeeSettings;
    use App\Support\Display;

    $taka = fn (int $paisa) => Display::money($paisa / 100);
    $enabled = \App\Support\TickBox::on('enabled', $settings['enabled']);
    $days = fn (array $list) => Display::digits(implode(', ', $list));
    $mode = old('invoice_mode', $settings['invoice_mode']);
    $plans = FeeSettings::plans();
@endphp

<x-layouts.admin :title="__('billing_settings.title')">
    @include('billing::partials.nav', ['active' => 'settings'])
    <div class="mb-6">
        <p class="text-sm font-medium text-indigo-700">{{ __('billing_settings.kicker') }}</p>
        <h1 class="mt-1 text-xl sm:text-2xl font-semibold text-gray-900">{{ __('billing_settings.title') }}</h1>
        <p class="mt-2 max-w-3xl text-sm leading-relaxed text-gray-600">{{ __('billing_settings.intro') }}</p>
    </div>

    <section class="card mb-6">
        <p class="text-sm font-semibold text-gray-900">{{ __('billing_settings.now') }}</p>
        <dl class="mt-3 grid grid-cols-2 gap-3 text-sm lg:grid-cols-4">
            <div @class(['rounded-lg px-3 py-2', 'bg-emerald-50' => $settings['enabled'], 'bg-gray-50' => ! $settings['enabled']])>
                <dt class="text-xs text-gray-500">{{ __('billing_settings.fields.enabled') }}</dt>
                <dd class="text-lg font-bold text-gray-900">{{ $settings['enabled'] ? __('billing_settings.on') : __('billing_settings.off') }}</dd>
            </div>
            <div class="rounded-lg bg-gray-50 px-3 py-2"><dt class="text-xs text-gray-500">{{ __('billing_settings.fields.trial_days') }}</dt><dd class="text-lg font-bold text-gray-900">{{ Display::number((string) $settings['trial_days']) }}</dd></div>
            <div class="rounded-lg bg-gray-50 px-3 py-2"><dt class="text-xs text-gray-500">{{ __('billing_settings.fields.grace_days') }}</dt><dd class="text-lg font-bold text-gray-900">{{ Display::number((string) $settings['grace_days']) }}</dd></div>
            <div class="rounded-lg bg-gray-50 px-3 py-2"><dt class="text-xs text-gray-500">{{ __('billing_settings.fields.invoice_mode') }}</dt><dd class="font-medium text-gray-900">{{ __('billing_settings.invoice_modes.'.$settings['invoice_mode'].'.title') }}</dd></div>
        </dl>
        @if (! $settings['enabled'])
            <p class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('billing_settings.pilot_note') }}</p>
        @endif
        @if ($counts !== [])
            <p class="mt-3 text-sm text-gray-600">
                <span class="font-medium text-gray-900">{{ __('billing_settings.counts') }}:</span>
                @foreach ($counts as $status => $n)
                    {{ __('business_subscriptions.options.status.'.$status) }} {{ Display::number((string) $n) }}@if (! $loop->last) · @endif
                @endforeach
                · <a href="{{ route('admin.business_subscriptions.index') }}" class="text-indigo-700 hover:underline">{{ __('billing_settings.see_list') }}</a>
            </p>
        @endif
    </section>

    <form method="POST" action="{{ route('admin.billing_settings.update') }}" class="space-y-6" novalidate>
        @csrf
        @method('PUT')

        <section class="card">
            <h2 class="font-semibold text-gray-900">{{ __('billing_settings.switch_title') }}</h2>
            <label class="mt-4 flex items-start">
                {{ \App\Support\TickBox::mark('enabled') }}<input type="checkbox" name="enabled" value="1" @checked($enabled) class="mr-3 mt-1 h-4 w-4 rounded border-gray-300 text-indigo-600">
                <span class="min-w-0 flex-1"><span class="block text-sm font-medium text-gray-900">{{ __('billing_settings.switch_on') }}</span><span class="help block">{{ __('billing_settings.switch_help') }}</span></span>
            </label>
            @if (! $settings['enabled'])
                <div class="mt-4 sm:w-1/2">
                    <x-form.text name="confirm_text" :label="__('billing_settings.fields.confirm_text')" :help="__('billing_settings.confirm_help')" maxlength="30" autocomplete="off" />
                </div>
            @endif
        </section>

        <section class="card">
            <h2 class="font-semibold text-gray-900">{{ __('billing_settings.days_title') }}</h2>
            <p class="mt-1 text-sm text-gray-500">{{ __('billing_settings.days_help') }}</p>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <x-form.number name="trial_days" :label="__('billing_settings.fields.trial_days')" :value="$settings['trial_days']" :decimals="0" required
                               :help="__('billing_settings.help.trial_days').' '.__('billing_settings.default', ['value' => Display::number((string) $defaults['trial_days'])])" />
                <x-form.number name="grace_days" :label="__('billing_settings.fields.grace_days')" :value="$settings['grace_days']" :decimals="0" required
                               :help="__('billing_settings.help.grace_days').' '.__('billing_settings.default', ['value' => Display::number((string) $defaults['grace_days'])])" />
            </div>
        </section>

        <section class="card">
            <h2 class="font-semibold text-gray-900">{{ __('billing_settings.invoice_title') }}</h2>
            <div class="mt-4 grid gap-3 sm:grid-cols-2">
                @foreach (array_keys(__('billing_settings.invoice_modes')) as $key)
                    <label @class(['flex items-start rounded-lg border p-4', 'border-indigo-600 bg-indigo-50 ring-2 ring-indigo-600/20' => $mode === $key, 'border-gray-200' => $mode !== $key])>
                        <input type="radio" name="invoice_mode" value="{{ $key }}" @checked($mode === $key) class="mr-3 mt-1 h-4 w-4 border-gray-300 text-indigo-600">
                        <span class="min-w-0 flex-1"><span class="block text-sm font-medium text-gray-900">{{ __('billing_settings.invoice_modes.'.$key.'.title') }}</span><span class="help block">{{ __('billing_settings.invoice_modes.'.$key.'.text') }}</span></span>
                    </label>
                @endforeach
            </div>
            @error('invoice_mode')<p class="error">{{ $message }}</p>@enderror
        </section>

        <section class="card">
            <h2 class="font-semibold text-gray-900">{{ __('billing_settings.free_title') }}</h2>
            <p class="mt-1 mb-4 text-sm text-gray-500">{{ __('billing_settings.free_help') }}</p>
            <x-form.checkboxes name="free_module_keys" :options="$moduleOptions" :value="$settings['free_module_keys']" />
        </section>

        <section class="card">
            <h2 class="font-semibold text-gray-900">{{ __('billing_settings.plans_title') }}</h2>
            <p class="mt-1 text-sm text-gray-500">{{ __('billing_settings.plans_help') }}</p>
            <ul class="mt-3 flex flex-wrap gap-2 text-sm">
                @foreach ($plans as $plan)
                    <li class="rounded-lg bg-gray-50 px-3 py-1.5">{{ FeeSettings::planName($plan['key']) }}: <span class="font-medium">{{ $taka((int) $plan['price_paisa']) }}</span></li>
                @endforeach
            </ul>
            <a href="{{ route('admin.billing_plans.index') }}" class="mt-3 inline-block text-sm text-indigo-700 hover:underline">{{ __('billing_settings.plans_link') }} →</a>
        </section>

        <section class="card">
            <h2 class="font-semibold text-gray-900">{{ __('billing_settings.issuer_title') }}</h2>
            <p class="mt-1 text-sm text-gray-500">{{ __('billing_settings.issuer_help') }}</p>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <x-form.text name="issuer_name" :label="__('billing_settings.fields.issuer_name')" :value="$settings['issuer_name']" required :maxlength="BillingSettings::get('issuer_name_max')" />
                <x-form.text name="issuer_address" :label="__('billing_settings.fields.issuer_address')" :value="$settings['issuer_address']" :maxlength="BillingSettings::get('issuer_address_max')" />
                <x-form.number name="vat_percent" :label="__('billing_settings.fields.vat_percent')" :value="$settings['vat_percent']" :decimals="2" required />
                <x-form.text name="issuer_bin" :label="__('billing_settings.fields.issuer_bin')" :value="$settings['issuer_bin']" :help="__('billing_settings.help.issuer_bin')" maxlength="20" inputmode="numeric" />
            </div>
        </section>

        <section class="card">
            <h2 class="font-semibold text-gray-900">{{ __('billing_settings.remind_title') }}</h2>
            <p class="mt-1 text-sm text-gray-500">{{ __('billing_settings.remind_help') }}</p>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <x-form.text name="trial_remind_days" :label="__('billing_settings.fields.trial_remind_days')" :value="$days($settings['trial_remind_days'])" :help="__('billing_settings.help.remind_days')" maxlength="30" inputmode="numeric" />
                <x-form.text name="grace_remind_days" :label="__('billing_settings.fields.grace_remind_days')" :value="$days($settings['grace_remind_days'])" :help="__('billing_settings.help.grace_remind_days')" maxlength="30" inputmode="numeric" />
            </div>
            <label class="mt-4 flex items-start">
                {{ \App\Support\TickBox::mark('remind_sms') }}<input type="checkbox" name="remind_sms" value="1" @checked(\App\Support\TickBox::on('remind_sms', $settings['remind_sms'])) class="mr-3 mt-1 h-4 w-4 rounded border-gray-300 text-indigo-600">
                <span class="min-w-0 flex-1"><span class="block text-sm font-medium text-gray-900">{{ __('billing_settings.fields.remind_sms') }}</span><span class="help block">{{ __('billing_settings.help.remind_sms') }}</span></span>
            </label>
        </section>

        <section class="card">
            <h2 class="font-semibold text-gray-900">{{ __('billing_settings.discount_title') }}</h2>
            <p class="mt-1 text-sm text-gray-500">{{ __('billing_settings.discount_moved') }}</p>
            <div class="mt-3 flex flex-wrap gap-4 text-sm">
                <a href="{{ route('admin.billing_discounts.edit') }}" class="text-indigo-700 hover:underline">{{ __('billing_discounts.title') }} →</a>
                <a href="{{ route('admin.billing_price_rules.index') }}" class="text-indigo-700 hover:underline">{{ __('billing_price_rules.title') }} →</a>
            </div>
        </section>

        <section class="card">
            <h2 class="font-semibold text-gray-900">{{ __('billing_settings.reason_title') }}</h2>
            <div class="mt-4">
                <x-form.textarea name="change_reason" :label="__('billing_settings.fields.change_reason')" :help="__('billing_settings.help.change_reason')" maxlength="200" rows="2" required />
            </div>
        </section>

        @allowed(BillingAdminKeys::SETTINGS_UPDATE)
        <div>
            <button type="submit" class="btn-primary h-11 px-6 !bg-indigo-600 hover:!bg-indigo-700">{{ __('billing_settings.save') }}</button>
        </div>
        @endallowed
    </form>
</x-layouts.admin>
