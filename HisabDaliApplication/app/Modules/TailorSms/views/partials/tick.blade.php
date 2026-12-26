{{-- M62.03 On the form of a new order: may this customer be sent an SMS. Only while the shop sends SMS, and only as long as the customer was not asked. Kept with Consents::set() after the order is made. Needs $party. Added by hand (batch 37). --}}
@php use App\Modules\TailorSms\Support\Consents; $shop = \App\Support\Access\CurrentBusiness::get(); @endphp
@if (Consents::worthAsking($shop) && ($party === null || Consents::of($shop, (string) $party->getKey()) === null))<x-form.checkbox name="sms_ok" :label="__('tailor_sms.consent.ask')" />@endif
