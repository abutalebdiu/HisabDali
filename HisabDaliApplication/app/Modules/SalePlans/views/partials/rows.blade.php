{{-- M63.05 Instalments that can be typed: a day and a sum each, two empty rows more. Needs $rows. Added by hand (batch 38). --}}
<p class="help">{{ __('sale_plans.form.rows_help') }}</p>
@error('rows')<p class="error">{{ $message }}</p>@enderror
<div class="mt-2 space-y-2">@foreach ([...$rows, ['due_on' => '', 'amount' => ''], ['due_on' => '', 'amount' => '']] as $i => $r)
    <div class="flex items-center gap-2"><span class="w-7 shrink-0 text-right text-sm text-gray-600">{{ \App\Support\Display::number($i + 1) }}.</span>
        <input type="date" name="rows[{{ $i }}][due_on]" value="{{ $r['due_on'] }}" aria-label="{{ __('sale_plans.fields.due_on') }}" @class(['input', 'input-error' => $errors->has('rows.'.$i.'.due_on')])>
        <input type="text" inputmode="decimal" name="rows[{{ $i }}][amount]" value="{{ \App\Support\Display::digits($r['amount']) }}" aria-label="{{ __('sale_plans.fields.row_amount') }}" @class(['input text-right', 'input-error' => $errors->has('rows.'.$i.'.amount')])></div>
    @foreach (['due_on', 'amount'] as $f)@error('rows.'.$i.'.'.$f)<p class="error">{{ $message }}</p>@enderror @endforeach
@endforeach</div>
