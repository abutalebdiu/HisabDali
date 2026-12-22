{{-- M33.03 The fields of a service plan. Needs $service, $asset, $meters, $parties. Added by hand (batch 21). --}}
@php
    use App\Modules\AssetCare\Models\AssetReading; use App\Modules\AssetCare\Models\AssetService; use App\Support\Display; $today = now('Asia/Dhaka')->toDateString();
    $num = fn (?float $n) => $n === null ? null : (floor($n) === $n ? (int) $n : $n);
@endphp
@foreach (['asset', 'asset_id', 'service'] as $field) @error($field)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
<x-form.text name="name" :label="__('asset_care.fields.name')" :value="$service->name" maxlength="100" required />
<fieldset class="rounded-lg border border-gray-200 p-3">
    <legend class="px-1 text-sm font-medium text-gray-700">{{ __('asset_care.fields.every') }} <span class="text-red-600">*</span></legend>
    <div class="grid gap-3 sm:grid-cols-2">
        <div>
            <label for="every_n" class="label">{{ __('asset_care.fields.every_n') }}</label>
            <div class="flex gap-2"><input type="text" id="every_n" name="every_n" inputmode="numeric" autocomplete="off" value="{{ old('every_n', Display::number($service->every_n)) }}" @class(['input', 'input-error' => $errors->has('every_n')])>
                <select name="every_unit" aria-label="{{ __('asset_care.fields.every_unit') }}" class="input">@foreach (AssetService::UNITS as $unit)<option value="{{ $unit }}" @selected(old('every_unit', $service->every_unit ?? 'month') === $unit)>{{ __('asset_care.units.'.$unit) }}</option>@endforeach</select></div>
            @error('every_n')<p class="error">{{ $message }}</p>@enderror @error('every_unit')<p class="error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="every_run" class="label">{{ __('asset_care.fields.every_run') }}</label>
            <div class="flex gap-2"><input type="text" id="every_run" name="every_run" inputmode="decimal" autocomplete="off" value="{{ old('every_run', Display::number($num($service->every_run))) }}" @class(['input', 'input-error' => $errors->has('every_run')])>
                <select name="run_kind" aria-label="{{ __('asset_care.fields.run_kind') }}" class="input">@foreach (AssetReading::KINDS as $kind)<option value="{{ $kind }}" @selected(old('run_kind', $service->run_kind ?? 'km') === $kind)>{{ __('asset_care.kinds.'.$kind) }}</option>@endforeach</select></div>
            @error('every_run')<p class="error">{{ $message }}</p>@enderror @error('run_kind')<p class="error">{{ $message }}</p>@enderror
        </div>
    </div>
    <p class="help">{{ __('asset_care.help.every') }}</p>
</fieldset>
<div class="grid gap-4 sm:grid-cols-2">
    <x-form.date name="start_on" :label="__('asset_care.fields.start_on')" :value="$service->start_on?->toDateString()" :max="$today" required :help="__('asset_care.help.start_on')" />
    <x-form.number name="start_value" :label="__('asset_care.fields.start_value')" :value="$num($service->start_value)" :decimals="1" :help="__('asset_care.help.start_value')" />
    @unless ($service->exists)<x-form.number name="now_value" :label="__('asset_care.fields.now_value')" :decimals="1" :help="__('asset_care.help.now_value')" />@endunless
    <x-form.number name="remind_days" :label="__('asset_care.fields.remind_days')" :value="$service->remind_days" :decimals="0" :help="__('asset_care.help.remind_days')" />
    <x-form.number name="remind_run" :label="__('asset_care.fields.remind_run')" :value="$num($service->remind_run)" :decimals="1" />
    <x-form.number name="expected" :label="__('asset_care.fields.expected')" :value="$service->expected_paisa === null ? null : $num($service->expected_paisa / 100)" :help="__('asset_care.help.expected')" />
    <x-form.select name="party_id" :label="__('asset_care.fields.party_id')" :options="$parties" :value="$service->party_id" />
    <x-form.textarea name="note" :label="__('asset_care.fields.note')" :value="$service->note" maxlength="500" />
</div>
