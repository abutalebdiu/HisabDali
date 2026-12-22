{{-- M79.03 The fields of a leave, for the office and the employee. Needs $kinds, $day (or null). Added by hand (batch 19). --}}
@php use App\Modules\HrLeave\Models\HrLeave; @endphp
<x-form.select name="kind_id" :label="__('hr_leave.fields.kind_id')" :options="$kinds->mapWithKeys(fn ($k) => [(string) $k->id => $k->name.' ('.__('hr_leave.show.'.($k->paid ? 'paid' : 'unpaid')).')'])->all()" required />
<x-form.date name="from" :label="__('hr_leave.fields.from')" :value="$day ?? null" required />
<x-form.date name="to" :label="__('hr_leave.fields.to')" :help="__('hr_leave.help.to')" />
<div>
    <label for="half_part" class="label">{{ __('hr_leave.fields.half_part') }}</label>
    <select id="half_part" name="half_part" @class(['input', 'input-error' => $errors->has('half_part')])>
        <option value="">{{ __('hr_leave.fields.whole_day') }}</option>
        @foreach (HrLeave::PARTS as $part)<option value="{{ $part }}" @selected(old('half_part') === $part)>{{ __('hr_leave.parts.'.$part) }}</option>@endforeach
    </select>
    <p class="help">{{ __('hr_leave.help.half_part') }}</p>
    @error('half_part')<p class="error">{{ $message }}</p>@enderror
</div>
<x-form.textarea name="reason" :label="__('hr_leave.fields.reason')" maxlength="300" :help="__('hr_leave.help.reason')" />
<div class="sm:col-span-2">
    <label for="paper" class="label">{{ __('hr_leave.fields.paper') }}</label>
    <input type="file" id="paper" name="paper" accept="image/jpeg,image/png,image/webp" class="input">
    <p class="help">{{ __('hr_leave.help.paper') }}</p>
    @error('paper')<p class="error">{{ $message }}</p>@enderror
</div>
