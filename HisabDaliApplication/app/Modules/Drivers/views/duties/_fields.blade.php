{{-- M37.03 Vehicle, driver, shift, hours and days, for giving and changing. Needs $duty, $vehicles, $drivers, $settings, $from (value of the first day), $fromLabel. Added by hand (batch 21). --}}
@php use App\Modules\Drivers\Models\VehicleDuty; use App\Support\Display; $f = fn (string $k) => __('vehicle_duties.fields.'.$k); $ticked = \App\Support\TickBox::picked('weekdays', $duty->weekdays ?? []); @endphp
<div class="grid gap-4 sm:grid-cols-2">
    <x-form.select name="asset_id" :label="$f('asset_id')" :options="$vehicles" :value="$duty->asset_id" required />
    <x-form.select name="driver_id" :label="$f('driver_id')" :options="$drivers" :value="$duty->driver_id" required />
    <fieldset class="sm:col-span-2">
        <legend class="label">{{ $f('shift') }} <span class="text-red-600" title="{{ __('ui.required_mark') }}">*</span></legend>
        <div class="grid grid-cols-3 gap-2 text-sm">
            @foreach (VehicleDuty::SHIFTS as $shift)<label class="flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2"><input type="radio" name="shift" value="{{ $shift }}" @checked(old('shift', $duty->shift) === $shift)> {{ __('vehicle_duties.shifts.'.$shift) }}</label>@endforeach
        </div>
        @error('shift')<p class="error">{{ $message }}</p>@enderror
    </fieldset>
    <x-form.date name="from_on" :label="$fromLabel" :value="$from" required />
    <x-form.date name="to_on" :label="$f('to_on')" :value="$duty->to_on?->toDateString()" :help="__('vehicle_duties.help.to_on')" />
</div>
<fieldset class="mt-4">
    <legend class="label">{{ $f('weekdays') }}</legend>
    {{ \App\Support\TickBox::mark('weekdays') }}
    <div class="grid grid-cols-3 gap-2 text-sm sm:grid-cols-7">
        @foreach ([6, 0, 1, 2, 3, 4, 5] as $day)<label class="flex items-center gap-2 rounded-lg border border-gray-200 px-2 py-2"><input type="checkbox" name="weekdays[]" value="{{ $day }}" @checked(in_array((string) $day, $ticked, true)) class="h-4 w-4 rounded border-gray-300 text-emerald-600"> {{ __('vehicle_duties.days.'.$day) }}</label>@endforeach
    </div>
    <p class="help">{{ __('vehicle_duties.help.weekdays') }}</p>
    @error('weekdays.*')<p class="error">{{ $message }}</p>@enderror
</fieldset>
<div class="mt-4 grid grid-cols-2 gap-4">
    <x-form.text type="time" name="starts_at" :label="$f('starts_at')" :value="$duty->clock('starts_at')" />
    <x-form.text type="time" name="ends_at" :label="$f('ends_at')" :value="$duty->clock('ends_at')" />
</div>
<p class="help">{{ __('vehicle_duties.help.hours', array_map(fn ($h) => Display::digits($h), array_intersect_key($settings, array_flip(['day_from', 'day_to', 'night_from', 'night_to'])))) }}</p>
<div class="mt-4"><x-form.text name="note" :label="$f('note')" :value="$duty->note" maxlength="200" /></div>
