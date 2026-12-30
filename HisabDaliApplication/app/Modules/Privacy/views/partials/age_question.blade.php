{{-- M26.04 "Are you 18?": two answers, none picked beforehand. The two inputs stand beside each other without a box around them, so that what comes after can follow the second one (peer/minor). Added by hand (batch 49). --}}
@php $said = old('is_minor'); @endphp
<input type="radio" name="is_minor" value="0" id="is_minor_0" @checked($said === '0') class="h-4 w-4 shrink-0 border-gray-300 text-emerald-600" @error('is_minor') aria-invalid="true" @enderror>
<label for="is_minor_0" class="mr-4 py-2 text-sm text-gray-900">{{ __('consents.age.yes') }}</label>
<input type="radio" name="is_minor" value="1" id="is_minor_1" @checked($said === '1') class="peer/minor h-4 w-4 shrink-0 border-gray-300 text-emerald-600" @error('is_minor') aria-invalid="true" @enderror>
<label for="is_minor_1" class="py-2 text-sm text-gray-900">{{ __('consents.age.no') }}</label>
