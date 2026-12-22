{{-- M26.05 The authenticator code of one form. Needs $id. Added by hand (batch 18). --}}
<x-form.text name="code" :id="$id" :label="__('system_health.restore.code')" inputmode="numeric" autocomplete="one-time-code" maxlength="20" required />
