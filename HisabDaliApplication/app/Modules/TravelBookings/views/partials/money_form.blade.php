{{--
    M44.03 Money in, folded until it is wanted; open when something in it was
    refused. Needs $booking, $accounts, $today, $amount (paisa to begin with),
    $open. Added by hand (batch 27).
--}}
@php $mine = collect($errors->keys())->contains(fn (string $k) => str_starts_with($k, 'receive_')); @endphp
<details id="receive" class="card" @if ($open || $mine) open @endif>
    <summary class="cursor-pointer font-semibold">{{ __('travel_bookings.forms.receive') }}</summary>
    <p class="mt-1 text-sm text-gray-600">{{ __('travel_bookings.help.receive') }}</p>
    <form method="POST" action="{{ route('panel.travel_bookings.receive', $booking) }}" class="mt-3 space-y-3" novalidate>
        @csrf <input type="hidden" name="receive_key" value="{{ old('receive_key', (string) Str::uuid()) }}">
        <div class="grid gap-3 sm:grid-cols-2">
            <x-form.number name="receive_amount" :label="__('travel_bookings.boxes.amount')" :value="\App\Modules\TravelBookings\Support\BookingWords::short($amount)" required />
            <x-form.select name="receive_account" :label="__('travel_bookings.boxes.account')" :options="$accounts" :value="array_key_first($accounts)" required />
            <x-form.date name="receive_day" :label="__('travel_bookings.boxes.day')" :value="$today" required />
            <x-form.text name="receive_note" :label="__('travel_bookings.boxes.note')" maxlength="120" />
        </div>
        @foreach (['receive_booking', 'receive_key'] as $field) @error($field)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
        <button type="submit" class="btn-primary">{{ __('travel_bookings.buttons.receive') }}</button>
    </form>
</details>
