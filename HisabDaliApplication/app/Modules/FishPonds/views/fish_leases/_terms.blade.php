{{-- M85.01 Term and money of a lease. Added by hand (batch 47). Needs $lease (or null), $renew, $remind, $today. --}}
@php
    use App\Modules\Farm\Support\LeaseTerms; $w = fn (string $k) => __('fish_leases.'.$k); $names = fn (string $set, array $keys) => collect($keys)->mapWithKeys(fn ($k) => [$k => __('plots.lease.'.$set.'.'.$k)])->all();
    $years = $renew && $lease->to_on ? $lease->from_on->diffInDays($lease->to_on) : null; $begin = \Carbon\CarbonImmutable::parse($today);
@endphp
<fieldset class="card"><legend class="float-left mb-2 w-full font-semibold">{{ $w('form.money') }}</legend>
    <div class="clear-both grid gap-4 sm:grid-cols-2">
        <x-form.date name="from_on" :label="$w('fields.from_on')" :value="$renew || ! $lease ? $today : $lease->from_on->toDateString()" required />
        <x-form.date name="to_on" :label="$w('fields.to_on')" :value="$years !== null ? $begin->addDays((int) $years)->toDateString() : ($renew ? null : $lease?->to_on?->toDateString())" :help="$w('form.to')" />
        <div class="sm:col-span-2"><x-form.number name="amount" :label="$w('fields.amount')" :value="$lease ? $lease->amount_paisa / 100 : null" :help="$w('form.amount')" class="text-lg" required /></div>
        <x-form.select name="freq" :label="$w('fields.freq')" :options="$names('freqs', LeaseTerms::FREQS)" :value="$lease?->freq ?? 'yearly'" required />
        <x-form.select name="timing" :label="$w('fields.timing')" :options="$names('timings', LeaseTerms::TIMINGS)" :value="$lease?->timing ?? 'advance'" required />
    </div>
</fieldset>
<details class="card" @if ($errors->hasAny(['first_due_on', 'remind_days', 'note'])) open @endif><summary class="cursor-pointer font-semibold">{{ $w('form.more') }}</summary>
    <div class="mt-3 grid gap-4 sm:grid-cols-2">
        <x-form.date name="first_due_on" :label="$w('fields.first_due_on')" :value="$renew ? null : $lease?->first_due_on?->toDateString()" :help="$w('form.first_due')" />
        <x-form.number name="remind_days" :label="$w('fields.remind_days')" :value="$remind" :decimals="0" />
        <div class="sm:col-span-2"><x-form.textarea name="note" :label="$w('fields.note')" :value="$lease?->note" maxlength="500" /></div>
    </div>
</details>
