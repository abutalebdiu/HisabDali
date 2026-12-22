{{--
    M24.12 / M32.04 The SMS admin pages in one row of tabs: packs, gateway cost,
    free SMS, sender IDs and the payment check. Added by hand; the admin side
    menu has one "SMS" entry (key sms) that opens the packs.
    @include('sms_packs::sms_packs._nav', ['active' => 'packs'])
--}}
@php
    $tabs = [
        'packs' => 'admin.sms_packs.index',
        'costs' => 'admin.sms_packs.costs',
        'grants' => 'admin.sms_grants.index',
        'sender_ids' => 'admin.sms_sender_ids.index',
        'payments' => 'admin.sms_payments.index',
        'codes' => 'admin.code_sms.index',
    ];
@endphp
<nav class="flex gap-1 overflow-x-auto mb-4 -mx-1 px-1" aria-label="SMS">
    @foreach ($tabs as $key => $route)
        @if (Route::has($route))
            <a href="{{ route($route) }}"
               @class(['whitespace-nowrap rounded-lg px-3 py-1.5 text-sm', 'bg-indigo-50 text-indigo-700 font-medium' => $active === $key, 'text-gray-600 hover:bg-gray-100' => $active !== $key])
               @if ($active === $key) aria-current="page" @endif>{{ __('sms_packs.nav.'.$key) }}</a>
        @endif
    @endforeach
</nav>
