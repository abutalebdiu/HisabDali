{{-- M47.02 Rules for invoices (/panel/free_invoices/settings). Needs $set (FreeSettings::of()). Added by hand (batch 29). --}}
<x-layouts.panel :title="__('free_invoices.settings.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('free_invoices.settings.title') }}</h1>
    @include('free_invoices::partials.nav', ['at' => 'settings'])
    <form method="POST" action="{{ route('panel.free_invoices.settings.save') }}" class="card max-w-2xl space-y-4" novalidate>@csrf @method('PUT')
        <div class="max-w-xs"><x-form.number name="due_days" :decimals="0" :label="__('free_invoices.settings.due_days')" :value="$set['invoice_due_days']" :help="__('free_invoices.settings.due_days_help')" required /></div>
        <p class="text-sm text-gray-600">{{ __('free_invoices.settings.pay_help') }}</p>
        <x-form.textarea name="pay_en" :label="__('free_invoices.settings.pay_en')" :value="$set['invoice_pay_en']" maxlength="600" />
        <x-form.textarea name="pay_bn" :label="__('free_invoices.settings.pay_bn')" :value="$set['invoice_pay_bn']" maxlength="600" />
        <x-form.checkbox name="late_notice" :label="__('free_invoices.settings.late_notice')" :checked="(bool) $set['invoice_late_notice']" :help="__('free_invoices.settings.late_help')" />
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
