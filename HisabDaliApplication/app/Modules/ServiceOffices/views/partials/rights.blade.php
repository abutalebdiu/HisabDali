{{-- M81.16 What somebody may do in an office, as big ticks. Needs $have (list of rights) and $own (a prefix for the ids). Added by hand (batch 48). --}}
<fieldset>
    <legend class="label">{{ __('service_offices.fields.rights') }}</legend>
    <div class="grid gap-2 sm:grid-cols-2">
        @foreach (\App\Modules\ServiceOffices\Models\OfficePerson::RIGHTS as $right)
            <label class="flex min-h-12 cursor-pointer items-start gap-2 rounded-lg border border-gray-300 px-3 py-2 text-sm has-checked:border-teal-600 has-checked:bg-teal-50"><input type="checkbox" name="rights[]" value="{{ $right }}" id="{{ $own }}_{{ $right }}" @checked(in_array($right, $have, true)) class="mt-0.5 h-4 w-4 accent-teal-600"> <span><span class="block font-medium text-gray-900">{{ __('service_offices.rights.'.$right) }}</span><span class="block text-xs text-gray-600">{{ __('service_offices.rights_help.'.$right) }}</span></span></label>
        @endforeach
    </div>
</fieldset>
