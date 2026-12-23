{{-- M47.01 The boxes of one entry of hours. Needs $projects, $picked, $today, $time (FreeTime or null). Added by hand (batch 29). --}}
@php use App\Modules\FreeTime\Support\Minutes; $f = fn (string $k) => __('free_time.fields.'.$k); @endphp
<x-form.select name="project_id" :label="$f('project_id')" :options="$projects" :value="$picked" required />
<div class="grid gap-3 sm:grid-cols-2"><x-form.text name="hours" :label="$f('hours')" :value="$time ? Minutes::short($time->minutes) : null" maxlength="40" required :help="__('free_time.help.hours')" /><x-form.date name="on_day" :label="$f('on_day')" :value="$time?->on_day->toDateString() ?? $today" :max="$today" required /></div>
<x-form.text name="words" :label="$f('words')" :value="$time?->words" maxlength="300" :help="__('free_time.help.words')" />
<x-form.checkbox name="billable" :label="$f('billable')" :checked="$time?->billable ?? true" />
