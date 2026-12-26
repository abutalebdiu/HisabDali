{{-- M62.03 On the page of an order: what the customer said about SMS, or the question. Needs $order. Only while the shop sends SMS. Added by hand (batch 37). --}}
@php
    use App\Modules\TailorSms\Support\Consents;
    $asks = $order->party_id !== null && \App\Support\Access\Access::allowsAny(\App\Modules\TailorSms\Controllers\TailorSmsController::WORKS) && Consents::worthAsking(\App\Support\Access\CurrentBusiness::get());
    $said = $asks ? Consents::of(\App\Support\Access\CurrentBusiness::get(), (string) $order->party_id) : null;
@endphp
@if ($asks)
    <form method="POST" action="{{ route('panel.tailor_sms.consent', $order->party_id) }}" class="mt-3 flex flex-wrap items-center gap-2 text-sm">@csrf
        <span class="text-gray-700">{{ __('tailor_sms.consent.'.($said === null ? 'question' : ($said ? 'said_yes' : 'said_no'))) }}</span>
        @if ($said !== true)<button type="submit" name="yes" value="1" class="btn-secondary">{{ __('tailor_sms.consent.yes') }}</button>@endif
        @if ($said !== false)<button type="submit" name="yes" value="0" class="btn-link text-gray-600">{{ __('tailor_sms.consent.no') }}</button>@endif
    </form>
@endif
