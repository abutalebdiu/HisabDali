{{--
    M32.07 The AI credit admin pages in one row of tabs. Added by hand; the
    admin side menu has one "AI ক্রেডিট" entry that opens the packs.
    @include('ai_credits::partials.nav', ['active' => 'packs'])
--}}
@php
    $tabs = [
        'packs' => 'admin.ai_credit_packs.index',
        'payments' => 'admin.ai_credit_payments.index',
        'wallets' => 'admin.ai_credit_wallets.index',
        'grants' => 'admin.ai_credit_grants.index',
        'settings' => 'admin.ai_credit_settings.edit',
    ];
@endphp
<nav class="flex gap-1 overflow-x-auto mb-4 -mx-1 px-1" aria-label="{{ __('ai_credit_settings.nav_label') }}">
    @foreach ($tabs as $key => $route)
        <a href="{{ route($route) }}"
           @class(['whitespace-nowrap rounded-lg px-3 py-1.5 text-sm', 'bg-indigo-50 text-indigo-700 font-medium' => $active === $key, 'text-gray-600 hover:bg-gray-100' => $active !== $key])
           @if ($active === $key) aria-current="page" @endif>{{ __('ai_credit_settings.nav.'.$key) }}</a>
    @endforeach
</nav>
