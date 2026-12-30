{{-- M85.05 Brood fish: fields shared by the add and edit forms. From "php artisan hisab:crud hatch_broods", then changed (batch 47). Needs $brood, $ponds, $species, $today. --}}
<div class="grid gap-4 sm:grid-cols-2">
    <x-form.text name="species" :label="__('hatch_broods.fields.species')" :value="$brood->species" required maxlength="80" list="hatch_species" :help="__('hatchery.help.species')" />@include('hatchery::partials.species')
    @if (! $brood->exists)
        <div class="grid grid-cols-2 gap-3"><x-form.number name="females" :label="__('hatchery.fields.females')" :decimals="0" class="text-lg" /><x-form.number name="males" :label="__('hatchery.fields.males')" :decimals="0" class="text-lg" /></div>
        <x-form.date name="since" :label="__('hatch_broods.fields.since')" :value="$today" :max="$today" required />
    @endif
    <x-form.number name="avg_kg" :label="__('hatchery.fields.avg_kg')" :value="$brood->avg_kg === null ? null : (float) $brood->avg_kg" :decimals="3" />
    @include('hatchery::partials.place', ['ponds' => $ponds, 'unit' => $brood->livestock_unit_id, 'place' => $brood->place])
    <x-form.select name="origin" :label="__('hatch_broods.fields.origin')" :value="$brood->origin ?? 'own'" required :options="__('hatch_broods.options.origin')" />
    <x-form.text name="origin_note" :label="__('hatch_broods.fields.origin_note')" :value="$brood->origin_note" maxlength="120" />
    <x-form.text name="note" :label="__('hatch_broods.fields.note')" :value="$brood->note" maxlength="300" />
</div>
