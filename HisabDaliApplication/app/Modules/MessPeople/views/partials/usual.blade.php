{{-- M54.01 Ordinary meals of a day: three rows of buttons 0, half, 1, 2. Needs $member. Added by hand (batch 33). --}}
@php use App\Modules\MessPeople\Support\MemberForm; @endphp
<fieldset>
    <legend class="label">{{ __('mess_people.fields.usual') }}</legend>
    <div class="grid gap-3 sm:grid-cols-3">
        @foreach (\App\Modules\Mess\Support\Mess::MEALS as $meal)
            @php $is = (int) old('usual.'.$meal, $member->usual[$meal] ?? 0); $steps = array_values(array_unique([...MemberForm::STEPS, $is])); sort($steps); @endphp
            <div><p class="mb-1 text-sm font-medium" id="usual_{{ $meal }}">{{ __('mess.meals.'.$meal) }}</p>
                <div class="flex gap-1" role="radiogroup" aria-labelledby="usual_{{ $meal }}">
                    @foreach ($steps as $step)
                        <label class="flex-1 cursor-pointer"><input type="radio" class="peer sr-only" name="usual[{{ $meal }}]" value="{{ $step }}" @checked($is === $step)><span class="block rounded-lg border border-gray-300 py-3 text-center text-lg peer-checked:border-emerald-700 peer-checked:bg-emerald-700 peer-checked:text-white peer-focus-visible:ring-2">{{ MemberForm::meals($step) }}</span></label>
                    @endforeach
                </div></div>
        @endforeach
    </div>
    <p class="help">{{ __('mess_people.form.usual_help') }}</p>@error('usual.*')<p class="error">{{ $message }}</p>@enderror
</fieldset>
