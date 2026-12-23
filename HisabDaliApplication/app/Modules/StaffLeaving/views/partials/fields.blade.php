{{-- M79.11 Why and when, for a new settlement and to put it right. Needs $employee (or null), $values, $new. Added by hand (batch 26). --}}
@php use App\Support\Display; $left = $employee?->isLeft() ? $employee->left_on : null; @endphp
<x-form.select name="why" :label="__('staff_leaving.fields.why')" :options="__('staff_leaving.whys')" :value="$values['why'] ?? null" :help="__('staff_leaving.help.why')" required />
<x-form.select name="job_kind" :label="__('staff_leaving.fields.job_kind')" :options="__('staff_leaving.job_kinds')" :value="$values['job_kind'] ?? 'permanent'" required />
@if ($left)<div><p class="label">{{ __('staff_leaving.fields.last_day') }}</p><input type="hidden" name="has_left" value="1"><p class="text-sm">{{ __('staff_leaving.help.last_day_fixed', ['day' => Display::date($left)]) }}</p>@error('last_day')<p class="error">{{ $message }}</p>@enderror</div>
@else<x-form.date name="last_day" :label="__('staff_leaving.fields.last_day')" :value="$values['last_day'] ?? null" :help="__('staff_leaving.help.last_day')" required />@endif
<x-form.date name="notice_on" :label="__('staff_leaving.fields.notice_on')" :value="$values['notice_on'] ?? null" :help="__('staff_leaving.help.notice_on')" />
@unless ($new)<x-form.date name="service_from" :label="__('staff_leaving.fields.service_from')" :value="$values['service_from'] ?? null" :help="__('staff_leaving.help.service_from')" required />@endunless
<x-form.textarea name="note" :label="__('staff_leaving.fields.note')" :value="$values['note'] ?? null" maxlength="500" :help="__('staff_leaving.help.note')" />
