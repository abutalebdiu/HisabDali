{{-- M19.05 Transport, days, hours and the relative to call: what an agent keeps alone. Needs $agent (may be null). Added by hand (batch 17). --}}
@php use App\Modules\Agents\Support\AgentSettings; @endphp
<div class="grid gap-4 sm:grid-cols-2">
    <x-form.select name="transport" :label="__('agents.fields.transport')" :value="$agent?->transport" :options="array_intersect_key(__('agents.transports'), (array) AgentSettings::get('transports'))" required />
    <div class="grid grid-cols-2 gap-3">
        <x-form.text type="time" name="from_time" :label="__('agents.fields.from_time')" :value="$agent?->from_time ?? '09:00'" required />
        <x-form.text type="time" name="to_time" :label="__('agents.fields.to_time')" :value="$agent?->to_time ?? '18:00'" required />
    </div>
    <x-form.checkboxes name="days" :label="__('agents.fields.days')" :value="$agent?->days ?? ['sat', 'sun', 'mon', 'tue', 'wed', 'thu']" :options="__('agents.days')" required />
    <x-form.text name="relative_name" :label="__('agents.fields.relative_name')" :value="$agent?->relative_name" maxlength="100" required />
    <x-form.mobile name="relative_mobile" :label="__('agents.fields.relative_mobile')" :value="$agent?->relative_mobile" :help="__('agents.apply.relative_help')" required />
</div>
