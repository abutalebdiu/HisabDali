{{-- M43.06 On the form of a new order: may this customer be sent an SMS. Only while the laundry sends SMS. Kept with Consents::set() after the order is made. Added by hand (batch 27). --}}
@if (\App\Modules\LaundrySms\Support\Consents::worthAsking(\App\Support\Access\CurrentBusiness::get()))<x-form.checkbox name="sms_ok" :label="__('laundry_sms.consent.ask')" />@endif
