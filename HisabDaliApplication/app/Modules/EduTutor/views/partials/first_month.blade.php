{{-- M75.02 From which month the fee counts, and another sum for the first one. Needs $months. Added by hand (batch 44). --}}
<div class="grid gap-4 sm:grid-cols-2"><x-form.select name="first_month" :label="__('tutor_tuitions.fields.first_month')" :value="array_keys($months)[1]" :options="$months" required />
    <x-form.number name="first_sum" :label="__('tutor_tuitions.fields.first_sum')" :help="__('tutor_tuitions.help.first_sum')" /></div>
