{{-- M82.02 Rules for orders and slips (/panel/rest_orders/settings). Needs $settings. Added by hand (batch 46). --}}
<x-layouts.panel :title="__('rest_orders.settings.title')">
    <a href="{{ route('panel.rest_orders.index') }}" class="btn-link !px-0">← {{ __('rest_orders.title') }}</a>
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ __('rest_orders.settings.title') }}</h1><p class="mb-4 text-sm text-gray-600">{{ __('rest_orders.settings.help') }}</p>
    <form method="POST" action="{{ route('panel.rest_orders.settings.save') }}" class="card max-w-2xl space-y-2" novalidate>@csrf
        <x-form.checkbox name="delivery_customer" :label="__('rest_orders.settings.fields.delivery_customer')" :checked="$settings['delivery_customer']" />
        <x-form.checkbox name="print_slip" :label="__('rest_orders.settings.fields.print_slip')" :checked="$settings['print_slip']" :help="__('rest_orders.settings.print_help')" />
        <x-form.select name="slip_paper" :label="__('rest_orders.settings.fields.slip_paper')" :options="__('rest_orders.settings.papers')" :value="$settings['slip_paper']" required />
        <button type="submit" class="btn-primary mt-4">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
