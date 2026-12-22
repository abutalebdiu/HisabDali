{{-- M18.03, M18.04 The admin's pages for online money in one row of tabs. Added by hand (batch 15): @include('online_payments::partials.nav', ['active' => 'payments']) --}}
<nav class="-mx-1 mb-4 flex gap-1 overflow-x-auto px-1" aria-label="{{ __('online_payment.nav.label') }}">
    @foreach (['desk' => 'admin.payment_desk.index', 'payments' => 'admin.online_payments.index', 'holds' => 'admin.online_payments.holds', 'payouts' => 'admin.seller_payouts.index', 'refunds' => 'admin.online_payments.refunds', 'statements' => 'admin.gateway_statements.index', 'gateways' => 'admin.payment_gateways.index'] as $key => $name)
        <a href="{{ route($name) }}" @class(['whitespace-nowrap rounded-lg px-3 py-1.5 text-sm', 'bg-indigo-50 font-medium text-indigo-700' => $active === $key, 'text-gray-600 hover:bg-gray-100' => $active !== $key])
           @if ($active === $key) aria-current="page" @endif>{{ __('online_payment.nav.'.$key) }}</a>
    @endforeach
</nav>
