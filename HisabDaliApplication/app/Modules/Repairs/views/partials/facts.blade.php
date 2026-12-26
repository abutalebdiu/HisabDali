{{-- M63.03 The thing, its fault, how it looks and what came with it, for a new ticket and a change. Needs $ticket (null = new; or the earlier one with $again), $faults, $again (bool). Added by hand (batch 38). --}}
@php
    use App\Modules\Repairs\Models\RepairTicket;
    $t = fn (string $f) => __('repairs.fields.'.$f); $again ??= false; $sent = old('_token') !== null;
    $pick = fn (string $f, $else = null) => is_array($v = old($f, $else)) ? '' : (string) $v;
    $kind = $pick('kind', $ticket?->kind ?? 'phone'); $fault = $pick('fault_id', $again ? null : $ticket?->fault_id); $on = $pick('on', $again ? null : ($ticket?->look['on'] ?? null));
    $marks = $sent ? (array) old('marks', []) : ($again ? [] : (array) ($ticket?->look['marks'] ?? [])); $came = $sent ? (array) old('came', []) : ($again ? [] : (array) $ticket?->came);
    $chip = 'inline-flex cursor-pointer items-center gap-2 rounded-lg border border-gray-300 px-3 py-2 has-[:checked]:border-emerald-600 has-[:checked]:bg-emerald-50';
@endphp
<section class="card mb-4"><h2 class="mb-2 font-semibold">{{ __('repairs.form.thing') }}</h2>
    <fieldset><legend class="label">{{ $t('kind') }}</legend><div class="flex flex-wrap gap-2 text-sm">@foreach (RepairTicket::KINDS as $one)<label class="{{ $chip }}"><input type="radio" name="kind" value="{{ $one }}" @checked($kind === $one)> {{ __('repairs.kind_choices.'.$one) }}</label>@endforeach</div>@error('kind')<p class="error">{{ $message }}</p>@enderror</fieldset>
    <div class="mt-3 grid gap-3 sm:grid-cols-2"><x-form.text name="model" :label="$t('model')" :value="$ticket?->model" maxlength="80" required :help="__('repairs.form.model_help')" /><x-form.text name="colour" :label="$t('colour')" :value="$ticket?->colour" maxlength="30" /></div>
    <div class="mt-3"><x-form.text name="imei" :label="$t('imei')" :value="$ticket?->imei" maxlength="50" autocomplete="off" :help="__('repairs.form.imei_help')" /></div>
</section>
<section class="card mb-4"><h2 class="mb-2 font-semibold">{{ __('repairs.form.fault') }}</h2>
    <fieldset><legend class="sr-only">{{ $t('fault_id') }}</legend><div class="flex flex-wrap gap-2 text-sm">@foreach ($faults as $one)<label class="{{ $chip }}"><input type="radio" name="fault_id" value="{{ $one->getKey() }}" @checked($fault === (string) $one->getKey())> {{ $one->label() }}</label>@endforeach</div>@error('fault_id')<p class="error">{{ $message }}</p>@enderror</fieldset>
    <div class="mt-3"><x-form.textarea name="fault" :label="$t('fault')" :value="$again ? null : $ticket?->fault" maxlength="300" rows="2" /></div>
    <fieldset class="mt-3"><legend class="label">{{ $t('look') }}</legend><div class="flex flex-wrap gap-2 text-sm">
        @foreach (RepairTicket::MARKS as $one)<label class="{{ $chip }}"><input type="checkbox" name="marks[]" value="{{ $one }}" @checked(in_array($one, $marks, true))> {{ __('repairs.marks.'.$one) }}</label>@endforeach
        @foreach (['yes', 'no'] as $one)<label class="{{ $chip }}"><input type="radio" name="on" value="{{ $one }}" @checked($on === $one)> {{ __('repairs.on.'.$one) }}</label>@endforeach</div></fieldset>
    <div class="mt-3"><x-form.text name="look_words" :label="$t('look_words')" :value="$again ? null : $ticket?->look_words" maxlength="200" /></div>
</section>
<section class="card mb-4"><h2 class="mb-2 font-semibold">{{ $t('came') }}</h2>
    @foreach (RepairTicket::CAME as $one)
        <fieldset class="flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-gray-100 py-2 text-sm first-of-type:border-t-0"><legend class="float-left w-28 font-medium">{{ __('repairs.came.'.$one) }}</legend>@foreach (['' => 'none', 'kept' => 'kept', 'given' => 'given'] as $value => $word)<label class="inline-flex items-center gap-1.5 py-1"><input type="radio" name="came[{{ $one }}]" value="{{ $value }}" @checked((is_string($came[$one] ?? '') ? ($came[$one] ?? '') : '') === $value)> {{ __('repairs.came_how.'.$word) }}</label>@endforeach</fieldset>
    @endforeach
    <div class="mt-2"><x-form.text name="came_words" :label="$t('came_words')" :value="$again ? null : $ticket?->came_words" maxlength="120" /></div>
    <p class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('repairs.lock') }}</p>
</section>
