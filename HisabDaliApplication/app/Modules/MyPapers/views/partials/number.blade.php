{{-- M56.02 The number: not needed, encrypted, and never put back into the page. Needs $myPaper. Added by hand (batch 34). --}}
<div><label for="number" class="label">{{ __('my_papers.fields.number') }}</label><input type="text" id="number" name="number" value="" autocomplete="off" maxlength="40" @class(['input', 'input-error' => $errors->has('number')])>
    <p class="help">{{ __('my_papers.form.number') }}@if ($myPaper->number_last4) {{ __('my_papers.form.keep_number') }}@endif</p>
    @if ($myPaper->number_last4 && ! request()->routeIs('panel.my_papers.renew'))<label class="mt-1 flex items-center gap-2 text-sm"><input type="checkbox" name="remove_number" value="1" class="h-5 w-5 rounded border-gray-300"> {{ __('my_papers.form.remove_number') }}</label>@endif
    @error('number')<p class="error" role="alert">{{ $message }}</p>@enderror</div>
