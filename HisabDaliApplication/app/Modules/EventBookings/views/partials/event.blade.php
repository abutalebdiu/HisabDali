{{-- M68.01 The event itself, for a new booking and a change. Needs $booking (null = new), $asked, $halls, $shifts. Added by hand (batch 40). --}}
@php $time = fn (?string $t) => $t === null ? null : substr($t, 0, 5); @endphp
<div class="space-y-3">
    <x-form.text name="title" :label="__('event_bookings.fields.title')" :value="$booking?->title" :help="$booking ? null : __('event_bookings.form.title_hint')" maxlength="120" required />
    <div class="grid grid-cols-2 gap-3"><x-form.select name="occasion" :label="__('event_bookings.fields.occasion')" :options="__('event_bookings.occasions')" :value="$booking?->occasion" /><x-form.date name="event_on" :label="__('event_bookings.fields.event_on')" :value="$booking?->event_on->toDateString() ?? ($asked['day'] ?? null)" required /></div>
    <div class="grid gap-3 sm:grid-cols-2"><x-form.select name="hall_id" :label="__('event_bookings.fields.hall_id')" :options="$halls" :value="$booking ? ($booking->hall_id ?? 'outside') : ($asked['hall'] ?? (count($halls) === 1 ? 'outside' : null))" required /><x-form.select name="shift_id" :label="__('event_bookings.fields.shift_id')" :options="$shifts" :value="$booking?->shift_id ?? ($asked['shift'] ?? null)" /></div>
    <x-form.text name="place" :label="__('event_bookings.fields.place')" :value="$booking?->place" :help="__('event_bookings.form.place_help')" maxlength="300" />
    <div class="grid grid-cols-2 gap-3"><x-form.number name="guests" :label="__('event_bookings.fields.guests')" :value="$booking?->guests ?? ($asked['guests'] ?? null)" :decimals="0" /><x-form.number name="charged_guests" :label="__('event_bookings.fields.charged_guests')" :value="$booking?->charged_guests" :decimals="0" :help="__('event_bookings.form.charged_help')" /></div>
    @if ($errors->has('fits') || old('fits'))<x-form.checkbox name="fits" :label="__('event_bookings.form.fits')" />@endif
    <x-form.checkboxes name="wants" :label="__('event_bookings.fields.wants')" :options="__('event_bookings.wants')" :value="$booking?->wants ?? []" />
    <details @if ($errors->hasAny(['starts_at', 'ends_at']) || $booking?->starts_at || $booking?->ends_at) open @endif><summary class="cursor-pointer text-sm text-emerald-800">{{ __('event_bookings.form.own_times') }}</summary>
        <div class="mt-2 grid grid-cols-2 gap-3"><x-form.text type="time" name="starts_at" :label="__('event_bookings.fields.starts_at')" :value="$time($booking?->starts_at)" /><x-form.text type="time" name="ends_at" :label="__('event_bookings.fields.ends_at')" :value="$time($booking?->ends_at)" /></div></details>
</div>
