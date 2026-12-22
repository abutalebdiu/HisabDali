{{-- M19.05 One district and some of its upazilas, each with only some unions if wanted. Needs $zones (AgentZone rows). Added by hand (batch 17). --}}
@php
    use App\Modules\Agents\Support\AgentSettings; use App\Support\Display;
    $district = old('district', $zones->first()?->district);
    $rows = max(2, min((int) AgentSettings::get('max_zones'), $zones->count() + 2));
@endphp
<div>
    <label for="district" class="label">{{ __('agents.fields.district') }} <span class="text-red-600">*</span></label>
    @include('site.partials.location-select', ['id' => 'district', 'selected' => $district, 'required' => true, 'placeholder' => __('location.district_first'), 'class' => 'input max-w-sm'.($errors->has('district') ? ' input-error' : '')])
    @error('district')<p class="error">{{ $message }}</p>@enderror
</div>
@for ($i = 0; $i < $rows; $i++)
    @php $zone = $zones->values()->get($i); @endphp
    <div class="grid gap-3 sm:grid-cols-2">
        <div>
            <label for="zone_{{ $i }}" class="label">{{ __('agents.fields.upazila') }} {{ Display::number($i + 1) }}</label>
            @include('site.partials.upazila-select', ['id' => 'zone_'.$i, 'name' => 'zones['.$i.'][upazila]', 'districtId' => 'district', 'selected' => old('zones.'.$i.'.upazila', $zone?->upazila), 'class' => 'input'.($errors->has('zones.'.$i.'.upazila') ? ' input-error' : '')])
            @error('zones.'.$i.'.upazila')<p class="error">{{ $message }}</p>@enderror
        </div>
        <x-form.text :name="'zones['.$i.'][unions]'" :label="__('agents.fields.unions')" :value="implode(', ', (array) $zone?->unions)" maxlength="500" />
    </div>
@endfor
@error('zones')<p class="error">{{ $message }}</p>@enderror
