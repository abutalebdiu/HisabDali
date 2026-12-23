{{-- M43.04 Where, when, who and what it costs. Needs $trip (or null), $kind, $order, $party, $address, $day, $areas, $people. Added by hand (batch 27). --}}
@php
    use App\Modules\Ledger\Support\Money;
    $noCharge = $order?->isBilled() ?? false;
    $known = $party ?? $order?->party;
@endphp
<section class="card mb-4 space-y-3">
    <x-form.textarea name="address" :label="__('laundry_trips.fields.address')" :value="$address" :help="__('laundry_trips.form.address_help')" maxlength="250" />
    @if ($known === null || blank($known->address))<x-form.checkbox name="keep_address" :label="__('laundry_trips.fields.keep_address')" />@endif
    @if ($areas !== [])<x-form.select name="area_id" :label="__('laundry_trips.fields.area_id')" :options="$areas" :value="$trip?->area_id" />@endif
    @if ($noCharge)<p class="text-sm text-gray-700">{{ __('laundry_trips.form.billed') }}</p>
    @else<x-form.number name="fee" :label="__('laundry_trips.fields.fee')" :value="$trip?->fee_typed ? Money::toTaka($trip->fee_paisa) : null" :help="__($areas === [] ? 'laundry_trips.form.fee_no_area' : 'laundry_trips.form.fee_help')" />@endif
</section>
<section class="card mb-4 space-y-3">
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
        <div class="col-span-2 sm:col-span-1"><x-form.date name="day" :label="__('laundry_trips.fields.day')" :value="$day" required /></div>
        <x-form.text type="time" name="from_time" :label="__('laundry_trips.fields.from_time')" :value="$trip?->from_time" />
        <x-form.text type="time" name="to_time" :label="__('laundry_trips.fields.to_time')" :value="$trip?->to_time" />
    </div>
    <x-form.select name="who" :label="__('laundry_trips.fields.who')" :options="$people" :value="$trip?->who()" :help="__('laundry_trips.form.who_help')" />
    <x-form.text name="note" :label="__('laundry_trips.fields.note')" :value="$trip?->note" maxlength="250" />
</section>
@foreach (['trip', 'work', 'party_id', 'order'] as $field)@error($field)<p class="error mb-2">{{ $message }}</p>@enderror @endforeach
