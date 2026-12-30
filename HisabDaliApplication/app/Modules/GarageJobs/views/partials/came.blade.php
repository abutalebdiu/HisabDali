{{-- M84.02 The meter, what was left inside, marks, the promised day, for a new card and a change. Needs $job (null = new), $last (last reading or null). Added by hand (batch 47). --}}
@php use App\Support\Display; $t = fn (string $f) => __('garage_jobs.fields.'.$f); @endphp
<div class="grid gap-3 sm:grid-cols-2">
    <div><x-form.number name="km" :label="$t('km')" :value="$job?->km" :decimals="0" class="text-lg" :help="$last ? __('garage_jobs.form.last_km', ['km' => Display::number($last->km), 'day' => Display::date($last->read_on)]) : null" />
        @if ($errors->has('km_ok'))<p class="error mt-2">{{ $errors->first('km_ok') }}</p><x-form.checkbox name="km_ok" :label="$t('km_ok')" />@endif</div>
    <x-form.date name="promised_on" :label="$t('promised_on')" :value="$job?->promised_on?->toDateString()" />
</div>
<div class="mt-3 grid gap-3 sm:grid-cols-2">
    <x-form.text name="inside" :label="$t('inside')" :value="$job?->inside" maxlength="200" :help="__('garage_jobs.form.inside_help')" />
    <x-form.text name="marks" :label="$t('marks')" :value="$job?->marks" maxlength="200" />
    <x-form.text name="fuel" :label="$t('fuel')" :value="$job?->fuel" maxlength="30" />
</div>
