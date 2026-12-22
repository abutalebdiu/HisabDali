{{-- M16.05 The district and the words of both asking forms. Needs $district. Added by hand (batch 17). --}}
<div>
    <label for="offer_district" class="label">{{ __('price_offer.fields.district') }} <span class="text-red-600">*</span></label>
    @include('site.partials.location-select', ['id' => 'offer_district', 'class' => 'input', 'selected' => old('district', $district), 'placeholder' => __('ui.select_one')])
    @error('district')<p class="error">{{ $message }}</p>@enderror
</div>
<x-form.textarea name="note" :label="__('price_offer.fields.note')" maxlength="500" />
