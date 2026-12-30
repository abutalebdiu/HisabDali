{{-- M84.05 On the form of a new job card: may this customer be sent an SMS (field sms_ok, kept with Consents::set() after the job is made). Only while the garage sends SMS and as long as the customer was not asked. $party optional. Added by hand (batch 47). --}}
@php use App\Modules\GarageReminders\Support\Consents; $garage = \App\Support\Access\CurrentBusiness::get(); @endphp
@if (Consents::worthAsking($garage) && (($party ?? null) === null || Consents::of($garage, (string) $party->getKey()) === null))<x-form.checkbox name="sms_ok" :label="__('garage_sms.consent.ask')" />@endif
