{{-- M26.03 one threshold box on the alert settings page: label, unit, allowed range and the default. Added by hand. --}}
@php use App\Support\Display; @endphp
<div>
    <label for="{{ $f['key'] }}" class="label">{{ __('system_health.settings.keys.'.$f['key']) }}</label>
    <div class="flex items-center gap-2">
        <input id="{{ $f['key'] }}" name="{{ $f['key'] }}" type="text" inputmode="decimal" value="{{ Display::digits((string) $f['value']) }}" class="input w-full sm:w-32"
               @disabled($f['disabled']) @error($f['key']) aria-invalid="true" aria-describedby="{{ $f['key'] }}-error" @enderror>
        <span class="text-sm text-gray-600 whitespace-nowrap">{{ __('system_health.settings.units.'.$f['unit']) }}</span>
    </div>
    <p class="mt-1 text-xs text-gray-500">{{ __('system_health.settings.range', ['min' => Display::digits((string) $f['range'][0]), 'max' => Display::digits((string) $f['range'][1]), 'default' => Display::digits((string) $f['default'])]) }}</p>
    @error($f['key'])<p id="{{ $f['key'] }}-error" class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
</div>
