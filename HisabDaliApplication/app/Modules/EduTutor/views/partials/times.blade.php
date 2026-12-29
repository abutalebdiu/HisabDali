{{-- M75.01 Days of the week and the time. Needs $lesson (or null). Added by hand (batch 44). --}}
@php use App\Modules\EduBatches\Support\Lessons; use App\Modules\Operations\Support\ScheduleRules; $a = $lesson ? Lessons::more($lesson) : []; @endphp
<x-form.checkboxes name="weekdays" :label="__('tutor_tuitions.fields.weekdays')" :options="array_combine(ScheduleRules::WEEKDAYS, array_map(fn ($d) => __('coaching_batches.weekdays.'.$d), ScheduleRules::WEEKDAYS))" :value="$lesson ? Lessons::weekdays($lesson) : []" required />
<div class="grid grid-cols-2 gap-4"><x-form.text type="time" name="from" :label="__('tutor_tuitions.fields.from')" :value="$a['from'] ?? null" class="!py-3 text-lg" required /><x-form.text type="time" name="until" :label="__('tutor_tuitions.fields.until')" :value="$a['until'] ?? null" class="!py-3 text-lg" required /></div>
@include('edu_tutor::partials.ask')
