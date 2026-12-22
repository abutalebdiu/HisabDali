{{--
    M24.11 The admin's fee pages in one row of tabs. Added by hand:
    @include('billing::partials.nav', ['active' => 'invoices'])
--}}
@php
    $tabs = [
        'overview' => 'admin.billing_overview.index',
        'invoices' => 'admin.platform_invoices.index',
        'payments' => 'admin.invoice_payments.index',
        'subscriptions' => 'admin.business_subscriptions.index',
        'plans' => 'admin.billing_plans.index',
        'prices' => 'admin.billing_price_rules.index',
        'discounts' => 'admin.billing_discounts.edit',
        'meters' => 'admin.billing_meters.index',
        'settings' => 'admin.billing_settings.edit',
    ];
@endphp
<nav class="flex gap-1 overflow-x-auto mb-4 -mx-1 px-1" aria-label="{{ __('billing.nav.label') }}">
    @foreach ($tabs as $key => $name)
        <a href="{{ route($name) }}"
           @class(['whitespace-nowrap rounded-lg px-3 py-1.5 text-sm', 'bg-indigo-50 text-indigo-700 font-medium' => $active === $key, 'text-gray-600 hover:bg-gray-100' => $active !== $key])
           @if ($active === $key) aria-current="page" @endif>{{ __('billing.nav.'.$key) }}</a>
    @endforeach
</nav>
