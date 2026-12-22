{{-- M79.01 Fields of an employee, for add and change. Needs $employee, $posts, $sections, $shifts, $logins, $samePerson. Added by hand (batch 18). --}}
@php
    use App\Modules\Hr\Models\Employee; use App\Modules\Hr\Support\HrSettings; use App\Support\Display;
    $local = fn (?string $m) => $m && str_starts_with($m, '+88') ? substr($m, 3) : $m;
@endphp
@if ($samePerson)
    <section class="card mb-4 border-amber-300 bg-amber-50" role="alert">
        <p class="text-sm text-amber-900">{{ $errors->first('same_person') }}</p>
        <label class="mt-2 flex items-center gap-2 text-sm font-medium"><input type="checkbox" name="same_person" value="1" class="h-5 w-5 rounded border-gray-300 text-emerald-600"> {{ __('hr.same_person') }}</label>
    </section>
@endif
<section class="card mb-4" aria-labelledby="who-title">
    <h2 id="who-title" class="mb-3 font-semibold">{{ __('hr.parts.who') }}</h2>
    <div class="grid gap-4 sm:grid-cols-2">
        <x-form.text name="name" :label="__('hr.fields.name')" :value="$employee->party?->name" required maxlength="100" />
        <x-form.mobile name="mobile" :label="__('hr.fields.mobile')" :value="$local($employee->party?->mobile)" :help="__('hr.help.mobile')" />
        <x-form.select name="post_id" :label="__('hr.fields.post_id')" :options="$posts" :value="$employee->post_id" />
        <x-form.text name="new_post" :label="__('hr.fields.new_post')" maxlength="60" :help="__('hr.help.new_post')" />
        <x-form.select name="section_id" :label="__('hr.fields.section_id')" :options="$sections" :value="$employee->section_id" />
        <x-form.text name="new_section" :label="__('hr.fields.new_section')" maxlength="60" :help="__('hr.help.new_post')" />
    </div>
</section>
<section class="card mb-4" aria-labelledby="job-title">
    <h2 id="job-title" class="mb-3 font-semibold">{{ __('hr.parts.job') }}</h2>
    <div class="grid gap-4 sm:grid-cols-2">
        <x-form.date name="joined_on" :label="__('hr.fields.joined_on')" :value="$employee->joined_on?->toDateString() ?? now('Asia/Dhaka')->toDateString()" :max="now('Asia/Dhaka')->toDateString()" required />
        <x-form.select name="pay_kind" :label="__('hr.fields.pay_kind')" :options="__('hr.pay_kinds')" :value="$employee->pay_kind" :help="__('hr.help.pay_kind')" required />
        <x-form.select name="shift_id" :label="__('hr.fields.shift_id')" :options="$shifts" :value="$employee->shift_id" :help="__('hr.help.shift_id')" />
        <x-form.select name="membership_id" :label="__('hr.fields.membership_id')" :options="$logins" :value="$employee->membership_id" :help="__('hr.help.membership_id')" />
    </div>
</section>
<section class="card mb-4" aria-labelledby="private-title">
    <h2 id="private-title" class="mb-1 font-semibold">{{ __('hr.parts.private') }}</h2>
    <p class="help mb-3">{{ __('hr.help.private') }}</p>
    <div class="grid gap-4 sm:grid-cols-2">
        <x-form.text name="emergency_name" :label="__('hr.fields.emergency_name')" :value="$employee->emergency_name" maxlength="100" />
        <x-form.text name="emergency_relation" :label="__('hr.fields.emergency_relation')" :value="$employee->emergency_relation" maxlength="40" />
        <x-form.mobile name="emergency_mobile" :label="__('hr.fields.emergency_mobile')" :value="$local($employee->emergency_mobile)" />
        <div>
            <label for="nid" class="label">{{ __('hr.fields.nid') }}</label>
            <input type="text" id="nid" name="nid" value="" inputmode="numeric" autocomplete="off" maxlength="25" @class(['input', 'input-error' => $errors->has('nid')])>
            <p class="help">{{ $employee->nid_last4 ? __('hr.help.nid_saved', ['last4' => Display::digits($employee->nid_last4)]) : __('hr.help.nid') }}</p>
            @if ($employee->nid_last4)<label class="mt-1 flex items-center gap-2 text-sm"><input type="checkbox" name="remove_nid" value="1" class="h-4 w-4 rounded border-gray-300"> {{ __('hr.fields.remove_nid') }}</label>@endif
            @error('nid')<p class="error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="photo" class="label">{{ __('hr.fields.photo') }}</label>
            <input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp" @class(['input', 'input-error' => $errors->has('photo')])>
            <p class="help">{{ $employee->photo_path ? __('hr.help.photo_saved') : __('hr.help.photo') }}</p>
            @error('photo')<p class="error">{{ $message }}</p>@enderror
        </div>
        <x-form.textarea name="note" :label="__('hr.fields.note')" :value="$employee->note" maxlength="500" />
    </div>
</section>
