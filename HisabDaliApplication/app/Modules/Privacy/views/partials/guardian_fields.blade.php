{{-- M26.04 The guardian of somebody under 18: name, relation, mobile, the button that sends the code, and the code. Needs $sendTo (address of the button). Used on sign-up and on the page before the account. Added by hand (batch 49). --}}
<p class="text-sm text-gray-700">{{ __('consents.guardian_intro') }}</p>
<x-auth.input name="guardian_name" icon="user" :label="__('consents.fields.guardian_name').' *'" maxlength="100" autocomplete="off" />
<x-form.select name="guardian_relation" :label="__('consents.fields.guardian_relation').' *'" class="h-12" :options="__('consents.options.guardian_relation')" />
<div class="flex flex-col gap-2 sm:flex-row sm:items-start">
    <div class="min-w-0 flex-1"><x-auth.input name="guardian_mobile" icon="phone" type="tel" :label="__('consents.fields.guardian_mobile').' *'" inputmode="tel" maxlength="20" autocomplete="off" :help="__('consents.guardian_mobile_help')" /></div>
    <button type="submit" formaction="{{ $sendTo }}" formnovalidate class="btn-secondary h-12 w-full justify-center rounded-lg whitespace-nowrap border-emerald-600 font-medium text-emerald-700 sm:mt-6 sm:w-auto">{{ __('consents.guardian_send') }}</button>
</div>
<x-auth.input name="guardian_otp" icon="shield" :label="__('consents.fields.guardian_otp').' *'" inputmode="numeric" maxlength="6" autocomplete="off" :placeholder="__('site.auth.otp_placeholder')" class="tracking-widest" :help="__('consents.guardian_otp_help')" />
<p class="text-xs text-gray-500">{{ __('consents.guardian_draft') }}</p>
