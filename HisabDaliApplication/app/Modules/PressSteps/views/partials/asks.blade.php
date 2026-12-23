{{-- M46.03 Inside a form that moves a job on: what has to be answered first (no consent to the proof, advance not in). Needs $asks (JobSteps::asks). No sum here: the workshop sees no money. Added by hand (batch 29). --}}
@if ($asks['proof'] && ! $asks['refused'])
    <div class="rounded-lg border border-amber-300 bg-amber-50 p-3"><p class="text-sm text-amber-900">{{ __('press_steps.ask.proof') }}</p><div class="mt-2 max-w-md"><x-form.text name="no_proof" :id="'no_proof_'.\Illuminate\Support\Str::random(6)" :label="__('press_steps.ask.proof_reason')" maxlength="200" required /></div></div>
@endif
@if ($asks['advance'])
    <div class="rounded-lg border border-amber-300 bg-amber-50 p-3"><p class="text-sm text-amber-900">{{ __('press_steps.ask.advance') }}</p><label class="mt-2 flex items-center gap-2 text-sm font-medium"><input type="checkbox" name="no_advance" value="1" class="h-5 w-5 rounded border-gray-300 text-emerald-600"> {{ __('press_steps.ask.advance_yes') }}</label>@error('no_advance')<p class="error">{{ $message }}</p>@enderror</div>
@endif
