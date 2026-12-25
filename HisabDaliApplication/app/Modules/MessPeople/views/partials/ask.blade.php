{{-- M54.01 "Is it the same person?": a box to tick beside a refusal. Needs $field (key of the error) and $name (start of the box's name, "" or "rows[3]"). Added by hand (batch 33). --}}
@if (($ask = (session('mess_ask') ?? [])[$field] ?? null) !== null)
    <label class="mt-1 flex items-center gap-2 rounded-lg bg-amber-50 p-2 text-sm"><input type="checkbox" name="{{ $name === '' ? $ask : $name.'['.$ask.']' }}" value="1"> {{ __('mess_people.form.'.$ask) }}</label>
@endif
