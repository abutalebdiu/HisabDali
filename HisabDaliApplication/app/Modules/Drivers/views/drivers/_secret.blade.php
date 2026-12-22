{{-- M37.02 A number that is never shown whole. Needs $name, $last4, $help, $mode. Added by hand (batch 21). --}}
<div>
    <label for="{{ $name }}" class="label">{{ __('drivers.fields.'.$name) }}</label>
    <input type="text" id="{{ $name }}" name="{{ $name }}" value="" inputmode="{{ $mode }}" autocomplete="off" maxlength="25" @class(['input', 'input-error' => $errors->has($name)])>
    <p class="help">{{ $last4 ? __('drivers.help.saved', ['last4' => \App\Support\Display::digits($last4)]) : $help }}</p>
    @if ($last4)<label class="mt-1 flex items-center gap-2 text-sm"><input type="checkbox" name="remove_{{ $name }}" value="1" class="h-4 w-4 rounded border-gray-300"> {{ __('drivers.fields.remove_'.$name) }}</label>@endif
    @error($name)<p class="error">{{ $message }}</p>@enderror
</div>
