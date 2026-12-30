{{-- M85.02 What he means to do with a cycle. Added by hand (batch 47). Needs $cycle (or null). --}}
<x-form.number name="target_g" :label="__('fish_cycles.fields.target_g')" :value="$cycle?->target_g" :decimals="0" />
<x-form.date name="planned_end_on" :label="__('fish_cycles.fields.planned_end_on')" :value="$cycle?->planned_end_on?->toDateString()" />
<div class="sm:col-span-2"><x-form.textarea name="note" :label="__('fish_cycles.fields.note')" :value="$cycle?->note" maxlength="500" /></div>
