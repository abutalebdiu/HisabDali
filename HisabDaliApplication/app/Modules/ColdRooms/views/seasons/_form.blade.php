{{-- M61.02 Name and days of a season. Needs $season (or null), $name. Added by hand (batch 37). --}}
<div class="sm:col-span-2"><x-form.text name="name" :label="__('cold_seasons.fields.name')" :value="$season?->name ?? $name" maxlength="80" required /></div>
<x-form.date name="starts_on" :label="__('cold_seasons.fields.starts_on')" :value="$season?->starts_on?->toDateString()" required />
<x-form.date name="ends_on" :label="__('cold_seasons.fields.ends_on')" :value="$season?->ends_on?->toDateString()" :help="__('cold_seasons.help.ends_on')" required />
<div class="sm:col-span-2"><x-form.text name="note" :label="__('cold_seasons.fields.note')" :value="$season?->note" maxlength="300" /></div>
