{{-- M18 The admin's commission pages in one row of tabs. Added by hand (batch 14): @include('commission::partials.nav', ['active' => 'dues']) --}}
@php
    $tabs = [
        'dues' => 'admin.seller_dues.index',
        'payments' => 'admin.seller_payments.index',
        'invoices' => 'admin.commission_invoices.index',
        'rules' => 'admin.commission_rules.index',
        'settings' => 'admin.commission_settings.edit',
    ];
@endphp
<nav class="flex gap-1 overflow-x-auto mb-4 -mx-1 px-1" aria-label="{{ __('seller_dues.nav.label') }}">
    @foreach ($tabs as $key => $name)
        <a href="{{ route($name) }}"
           @class(['whitespace-nowrap rounded-lg px-3 py-1.5 text-sm', 'bg-indigo-50 text-indigo-700 font-medium' => $active === $key, 'text-gray-600 hover:bg-gray-100' => $active !== $key])
           @if ($active === $key) aria-current="page" @endif>{{ __('seller_dues.nav.'.$key) }}</a>
    @endforeach
</nav>
