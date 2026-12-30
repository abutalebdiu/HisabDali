{{--
    Photos in the form of an entry (the form needs enctype="multipart/form-data"):

        @include('documents::partials.photo_field', ['type' => 'activity'])

    type: activity, bill_run or voucher; label: other words; have: how many it has already. Files of a refused form are gone, so
    the person is told to choose them again. Added by hand (batch 50).
--}}
@php
    $photoMost = \App\Modules\Documents\Support\RecordPhotos::most($type);
    $photoErrors = array_unique(array_merge($errors->get('photos'), \Illuminate\Support\Arr::flatten($errors->get('photos.*'))));
@endphp
<div>
    <label for="photos" class="label">{{ $label ?? __('record_photos.field.'.$type) }}</label>
    <input type="file" id="photos" name="photos[]" multiple accept="image/*{{ \App\Modules\Documents\Support\RecordPhotos::takesPdf($type) ? ',application/pdf' : '' }}" class="block w-full text-sm" aria-describedby="photos_help" @if ($photoErrors !== []) aria-invalid="true" @endif>
    <p id="photos_help" class="help">{{ __('record_photos.help.photo', ['max' => \App\Support\Display::number($photoMost)]) }} {{ __('record_photos.help.who') }}</p>
    @if (session()->hasOldInput())<p class="help !text-amber-800">{{ __('record_photos.help.again') }}</p>@endif
    @foreach ($photoErrors as $photoError)<p class="error">{{ $photoError }}</p>@endforeach
</div>
