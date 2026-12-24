{{-- M53.01 The four levels with an example each, as a choice. Needs $chosen. Added by hand (batch 32). --}}
@php $chosen = old('level', $chosen ?? null); @endphp
<fieldset class="mb-4">
    <legend class="label">{{ __('family.members.level') }}</legend>
    <div class="grid gap-2">
        @foreach (\App\Modules\Family\Support\Levels::ALL as $level)
            <label class="flex cursor-pointer items-start gap-3 rounded-lg border border-gray-300 p-3">
                <input type="radio" name="level" value="{{ $level }}" class="mt-1" @checked($chosen === $level)>
                <span><span class="font-medium">{{ __('family.levels.'.$level.'.name') }}</span><span class="block text-sm text-gray-600">{{ __('family.levels.'.$level.'.about') }}</span><span class="block text-xs text-gray-500">{{ __('family.levels.'.$level.'.example') }}</span></span>
            </label>
        @endforeach
    </div>
    @error('level')<p class="error">{{ $message }}</p>@enderror
</fieldset>
