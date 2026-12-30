{{-- M85.05 A pond or tank of the list, or a place in own words. Needs $ponds, $unit, $place. Added by hand (batch 47). --}}
@if ($ponds !== [])<x-form.select name="livestock_unit_id" :label="__('hatchery.fields.livestock_unit_id')" :options="$ponds" :value="$unit" />@endif
<x-form.text name="place" :label="__($ponds === [] ? 'hatchery.fields.livestock_unit_id' : 'hatchery.fields.place')" :value="$place" maxlength="80" />
