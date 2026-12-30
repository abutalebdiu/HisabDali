{{--
    M22.07 Dashboard card: SMS left, with a warning when low or used up.
    Written by hand for other modules' pages (the dashboard, M10.05):

        @include('sms::partials.balance_card')
        @include('sms::partials.balance_card', ['business' => $business])
        @include('sms::partials.balance_card', ['only_low' => true])      only while the low or empty alert stands

    Shows nothing to people who may not see the SMS balance
    (core.notification.sms.view) or when no business is open.
--}}
@php
    $smsBusiness = $business ?? \App\Support\Access\CurrentBusiness::get();
@endphp

@if ($smsBusiness && (! ($only_low ?? false) || \App\Modules\Sms\Models\SmsWalletAccount::query()->withoutGlobalScope('business')->where('business_id', $smsBusiness->getKey())->whereNotNull('alert_level')->exists()) && \App\Support\Access\Access::allows('core.notification.sms.view'))
    @php
        $smsLeft = \App\Modules\Sms\Support\SmsWallet::balance($smsBusiness);
        $smsLow = \App\Modules\Sms\Support\SmsWallet::isLow($smsBusiness);
    @endphp
    <div @class(['card !p-4', 'mb-3' => $only_low ?? false, 'ring-1 ring-rose-200' => $smsLeft === 0, 'ring-1 ring-amber-200' => $smsLeft > 0 && $smsLow])>
        <div class="flex items-start justify-between gap-2">
            <p class="text-sm text-gray-600">{{ __('sms.card.title') }}</p>
            @if ($smsLeft === 0)
                <span class="rounded-full bg-rose-100 text-rose-800 px-2 py-0.5 text-xs">{{ __('sms.card.empty') }}</span>
            @elseif ($smsLow)
                <span class="rounded-full bg-amber-100 text-amber-800 px-2 py-0.5 text-xs">{{ __('sms.card.low') }}</span>
            @endif
        </div>
        <p @class(['text-2xl font-semibold mt-1', 'text-rose-700' => $smsLeft === 0, 'text-amber-700' => $smsLeft > 0 && $smsLow])>{{ __('sms.card.left', ['count' => \App\Support\Display::quantity($smsLeft)]) }}</p>
        <a href="{{ route('panel.sms.balance') }}" class="btn-link !px-0 text-sm">{{ __('sms.card.view') }} →</a>
    </div>
@endif
