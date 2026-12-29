{{-- M68.01 Discount (for who sees sums) and a note. Needs $booking (null = new), $see. Added by hand (batch 40). --}}
<details class="mt-3" @if ($errors->hasAny(['discount_value', 'note']) || filled(old('discount_value')) || $booking?->discount_paisa || filled($booking?->note)) open @endif><summary class="cursor-pointer text-sm text-emerald-800">{{ __($see ? 'event_bookings.form.discount' : 'event_bookings.fields.note') }}</summary>
    @if ($see)<div class="mt-2 grid grid-cols-2 gap-3"><x-form.number name="discount_value" :label="__('event_bookings.fields.discount_value')" :value="$booking?->discount_value === null ? null : rtrim(rtrim((string) $booking->discount_value, '0'), '.')" /><x-form.select name="discount_type" :label="__('event_bookings.fields.discount_type')" :options="__('event_bookings.discount_types')" :value="$booking?->discount_type ?? 'amount'" /></div>
        <p class="help">{{ __('event_bookings.form.discount_help') }}</p>@endif
    <div class="mt-2"><x-form.textarea name="note" :label="__('event_bookings.fields.note')" :value="$booking?->note" maxlength="500" /></div>
</details>
