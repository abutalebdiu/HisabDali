{{-- M33.03 The quick form for km or hours of one asset. Needs $asset, $kind, $from (readings, asset or service), $service (or null), $full (the tick for a new meter). Added by hand (batch 21). --}}
@php use App\Modules\AssetCare\Models\AssetReading; $today = now('Asia/Dhaka')->toDateString(); @endphp
<form method="POST" action="{{ route('panel.asset_services.readings.store') }}" class="space-y-3" novalidate>
    @csrf
    <input type="hidden" name="asset_id" value="{{ $asset->getKey() }}">
    <input type="hidden" name="from" value="{{ $from }}">
    @if ($service ?? null)<input type="hidden" name="service" value="{{ $service->getKey() }}">@endif
    <div class="flex flex-wrap items-end gap-2">
        <div class="min-w-[7rem] flex-1"><x-form.number name="value" id="reading_value" :label="__('asset_care.fields.value')" :decimals="1" required /></div>
        <div><label for="reading_kind" class="sr-only">{{ __('asset_care.fields.kind') }}</label><select id="reading_kind" name="kind" class="input">@foreach (AssetReading::KINDS as $k)<option value="{{ $k }}" @selected(old('kind', $kind) === $k)>{{ __('asset_care.kinds.'.$k) }}</option>@endforeach</select></div>
        <div><x-form.date name="read_on" :label="__('asset_care.fields.read_on')" :value="$today" :max="$today" required /></div>
        <button type="submit" class="btn-secondary">{{ __('ui.save') }}</button>
    </div>
    @if ($full ?? false)
        <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="new_meter" value="1" @checked(old('new_meter')) class="mt-0.5 h-5 w-5 rounded border-gray-300"> <span>{{ __('asset_care.fields.new_meter') }}<span class="help block">{{ __('asset_care.help.new_meter') }}</span></span></label>
        @error('new_meter')<p class="error">{{ $message }}</p>@enderror
        <x-form.text name="reason" id="reading_reason" :label="__('asset_care.fields.reason')" maxlength="200" />
    @endif
</form>
