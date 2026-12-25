{{-- M54.01 Pick a free seat, or none. Needs $seats (id => label) and $none. Added by hand (batch 33). --}}
<div><label for="seat_id" class="label">{{ __('mess_members.fields.seat_id') }}</label>
    <select id="seat_id" name="seat_id" @class(['input', 'input-error' => $errors->has('seat_id')])><option value="">{{ $none }}</option>@foreach ($seats as $id => $label)<option value="{{ $id }}" @selected(old('seat_id') === $id)>{{ $label }}</option>@endforeach</select>
    @error('seat_id')<p class="error">{{ $message }}</p>@enderror</div>
