{{-- M69.02 People, by whom, note: the same for a new booking and a change. Needs $stay (null = new), $people (shown at the start). Added by hand (batch 41). --}}
@php $asked_by = old('asked_by', $stay?->asked_by ?? ($asked['desk'] ?? false ? 'desk' : 'phone')); @endphp
<div class="space-y-3">
    <div class="grid grid-cols-2 gap-3"><x-form.number name="adults" :label="__('hotel_stays.fields.adults')" :value="$stay?->adults ?? $people" :decimals="0" required /><x-form.number name="children" :label="__('hotel_stays.fields.children')" :value="$stay?->children" :decimals="0" /></div>
    @if ($errors->has('fits') || old('fits'))<x-form.checkbox name="fits" :label="__('hotel_stays.form.fits')" />@endif
    <fieldset><legend class="label">{{ __('hotel_stays.fields.asked_by') }}</legend><div class="flex flex-wrap gap-2">@foreach (App\Modules\HotelStays\Models\HotelStay::ASKED_BY as $by)<label class="cursor-pointer"><input type="radio" name="asked_by" value="{{ $by }}" class="peer sr-only" @checked($asked_by === $by)><span class="block rounded-lg border border-gray-200 px-3 py-2 text-sm peer-checked:border-emerald-600 peer-checked:bg-emerald-50 peer-focus-visible:ring-2 peer-focus-visible:ring-emerald-600">{{ __('hotel_stays.asked_by.'.$by) }}</span></label>@endforeach</div>@error('asked_by')<p class="error">{{ $message }}</p>@enderror</fieldset>
    @includeIf('hotel_agents::partials.select', ['stay' => $stay])
    <x-form.text name="agent_ref" :label="__('hotel_stays.fields.agent_ref')" :value="$stay?->agent_ref" maxlength="60" />
    <x-form.textarea name="note" :label="__('hotel_stays.fields.note')" :value="$stay?->note" maxlength="500" rows="2" />
</div>
