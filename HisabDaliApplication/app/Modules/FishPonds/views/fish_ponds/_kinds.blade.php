{{-- M85.01 What a pond is used for and what it is. Added by hand (batch 47). Needs $fish (row of fish_ponds or null) and $use when new. --}}
<div class="grid gap-4 sm:col-span-2 sm:grid-cols-2">
    <div><label for="use" class="label">{{ __('fish_ponds.fields.use') }}</label><select id="use" name="use" class="input">@foreach ((array) __('fish_ponds.options.use') as $key => $name)<option value="{{ $key }}" @selected(old('use', $fish?->use ?? $use ?? 'grow') === $key)>{{ $name }}</option>@endforeach</select>@error('use')<p class="error">{{ $message }}</p>@enderror</div>
    <div><label for="kind" class="label">{{ __('fish_ponds.fields.kind') }}</label><select id="kind" name="kind" class="input">@foreach ((array) __('fish_ponds.options.kind') as $key => $name)<option value="{{ $key }}" @selected(old('kind', $fish?->kind ?? 'pond') === $key)>{{ $name }}</option>@endforeach</select>@error('kind')<p class="error">{{ $message }}</p>@enderror</div>
</div>
