{{-- M75.02 On which day the fee is given, and for which month. Needs $place (or null). Added by hand (batch 44). --}}
<div class="grid gap-4 sm:grid-cols-2"><x-form.number name="due_day" :label="__('tutor_tuitions.fields.due_day')" :value="$place?->due_day" :decimals="0" :help="__('tutor_tuitions.help.due_day')" required />
    <x-form.select name="pays" :label="__('tutor_tuitions.fields.pays')" :value="$place?->pays" :options="__('tutor_tuitions.pays')" required /></div>
