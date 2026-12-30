{{-- One question with radios. Needs $name, $legend (or null), $picked, $options; $help. Added by hand (batch 46). --}}
<fieldset @error($name) aria-invalid="true" aria-describedby="{{ $name }}_error" @enderror>
    @if ($legend)<legend class="label">{{ $legend }}</legend>@endif
    <div class="grid gap-2">
        @foreach ($options as $key => $text)
            <label class="flex items-start gap-2 rounded-lg border border-gray-200 px-3 py-2 text-sm hover:bg-gray-50">
                <input type="radio" name="{{ $name }}" value="{{ $key }}" @checked($picked === (string) $key) class="mt-0.5 size-4 border-gray-300 text-emerald-600">
                <span>{{ $text }}</span>
            </label>
        @endforeach
    </div>
    @isset($help)<p class="help">{{ $help }}</p>@endisset
    @error($name)<p id="{{ $name }}_error" class="error">{{ $message }}</p>@enderror
</fieldset>
