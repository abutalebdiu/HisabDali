{{-- M31.03 The settings of one module, made from config business.module_settings. Needs $business, $code, $fields, $values. Added by hand (batch 49). --}}
@php use App\Modules\ModuleRegistry\Support\ModuleCatalog; use App\Modules\ModuleRegistry\Support\ModuleSettings; $name = ModuleCatalog::name($code); @endphp
<x-layouts.panel :title="__('business_modules.settings.title', ['name' => $name])">
    <a href="{{ route('panel.modules.index') }}" class="btn-link !px-0">← {{ __('business_modules.title') }}</a>
    <h1 class="mb-4 mt-1 text-xl font-semibold sm:text-2xl">{{ __('business_modules.settings.title', ['name' => $name]) }}</h1>
    <form method="POST" action="{{ route('panel.modules.settings.update', $code) }}" class="card max-w-2xl space-y-4">
        @csrf
        @method('PUT')
        <input type="hidden" name="version" value="{{ $business->config_version }}">
        @error('settings')<p class="error" role="alert">{{ $message }}</p>@enderror
        @foreach ($fields as $key => $field)
            @php $start = __('business_modules.settings.start', ['value' => ModuleSettings::show($field, $field['type'] === 'bool' ? (bool) config('hisabdali.'.$field['from']) : (int) config('hisabdali.'.$field['from']))]); @endphp
            @if ($field['type'] === 'bool')
                <x-form.checkbox name="settings[{{ $key }}]" :label="ModuleSettings::word($field['label'])" :checked="$values[$key]" :help="ModuleSettings::word($field['help']).' '.$start" />
            @else
                <x-form.number name="settings[{{ $key }}]" :label="ModuleSettings::word($field['label']).' ('.ModuleSettings::word($field['unit']).')'" :value="$values[$key]" :decimals="0" :help="ModuleSettings::word($field['help']).' '.$start" required />
            @endif
        @endforeach
        <button type="submit" class="btn-primary h-11">{{ __('business_modules.settings.save') }}</button>
    </form>
</x-layouts.panel>
