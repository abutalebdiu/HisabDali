{{-- M53.01 Fields of a login: mobile, level, and the way in for a number without an account. Whether a number has an account is told by nobody here. Added by hand (batch 32). --}}
<div class="mb-4 max-w-sm"><x-form.mobile name="mobile" :label="__('staff.fields.mobile')" /></div>
@include('family::partials.levels', ['chosen' => null])
<fieldset class="mb-4">
    <legend class="label">{{ __('family.members.access') }}</legend>
    <label class="flex items-center gap-2"><input type="radio" name="access" value="invite" @checked(old('access', 'invite') === 'invite')> {{ __('family.members.access_invite') }}</label>
    <label class="mt-1 flex items-center gap-2"><input type="radio" name="access" value="password" @checked(old('access') === 'password')> {{ __('family.members.access_password') }}</label>
    <div class="mt-2 grid gap-3 sm:grid-cols-2">
        <div><label for="temp_password" class="label">{{ __('staff.fields.temp_password') }}</label><input type="password" id="temp_password" name="temp_password" class="input" minlength="8" maxlength="64" autocomplete="new-password">@error('temp_password')<p class="error">{{ $message }}</p>@enderror</div>
        <div><label for="temp_password_confirmation" class="label">{{ __('staff.fields.temp_password_confirmation') }}</label><input type="password" id="temp_password_confirmation" name="temp_password_confirmation" class="input" minlength="8" maxlength="64" autocomplete="new-password"></div>
    </div>
    <p class="help">{{ __('family.members.password_help') }}</p>
    @include('staff::staff.partials.sms_tick', ['quiet' => true, 'hint' => __('family.members.sms_hint')])
</fieldset>
