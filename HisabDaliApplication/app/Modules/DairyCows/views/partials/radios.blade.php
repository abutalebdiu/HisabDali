{{-- M58 Big buttons to choose one thing. Needs $name, $label, $options (value => words), $value; $required. Added by hand (batch 35). --}}
<fieldset><legend class="label">{{ $label }}@if ($required ?? false) <span class="text-red-600" title="{{ __('ui.required_mark') }}">*</span>@endif</legend>
    <div class="flex flex-wrap gap-2 text-sm">@foreach ($options as $v => $word)<label class="flex min-h-11 items-center gap-2 rounded-lg border border-gray-200 px-3 py-2"><input type="radio" name="{{ $name }}" value="{{ $v }}" class="h-5 w-5" @checked(! is_array(old($name)) && (string) old($name, $value) === (string) $v)> {{ $word }}</label>@endforeach</div>
    @error($name)<p class="error">{{ $message }}</p>@enderror
</fieldset>
