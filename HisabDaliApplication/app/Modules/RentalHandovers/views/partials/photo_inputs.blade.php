{{-- M39.02 Boxes for pictures, one for each side of the vehicle and one for several others. Works with the camera of a phone and without javascript. Needs $max. Added by hand (batch 24). --}}
@php use App\Modules\RentalHandovers\Models\RentalHandoverPhoto; use App\Support\Display; @endphp
<div class="grid gap-3 sm:grid-cols-2">
    @foreach (RentalHandoverPhoto::PLACES as $place)
        <div>
            <label for="photo_{{ $place }}" class="label">{{ __('rental_handovers.places.'.$place) }}</label>
            <input type="file" id="photo_{{ $place }}" name="photos[{{ $place }}]{{ $place === 'other' ? '[]' : '' }}" @if ($place === 'other') multiple @endif accept="image/jpeg,image/png,image/webp" class="input h-auto py-2">
        </div>
    @endforeach
</div>
<p class="help">{{ __('rental_handovers.photo.help', ['max' => Display::number($max)]) }}</p>
@error('photos')<p class="error">{{ $message }}</p>@enderror
