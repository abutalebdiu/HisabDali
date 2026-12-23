{{-- M45.05 The paper of one deduction, folded. Needs $row. Added by hand (batch 28). --}}
@php $box = 'cut_'.$row->getKey(); @endphp
<details class="mt-2 text-sm"><summary class="cursor-pointer text-emerald-800">{{ __('con_bills.deduction.write') }}: {{ __('con_bills.deduction.'.$row->kind.'_short') }}</summary>
    <form method="POST" action="{{ route('panel.con_bills.deductions.paper', $row) }}" class="mt-2 flex flex-wrap items-end gap-2">@csrf
        <div><label class="label" for="{{ $box }}_no">{{ __('con_bills.fields.no') }}</label><input id="{{ $box }}_no" name="no" value="{{ $row->paper_no }}" maxlength="80" class="input"></div>
        <div><label class="label" for="{{ $box }}_on">{{ __('con_bills.fields.on') }}</label><input type="date" id="{{ $box }}_on" name="on" value="{{ $row->paper_on?->toDateString() }}" class="input"></div>
        <label class="flex items-center gap-2 py-2"><input type="checkbox" name="got" value="1" class="size-4" @checked($row->hasPaper())>{{ __('con_bills.fields.got') }}</label>
        <button type="submit" class="btn-secondary">{{ __('ui.save') }}</button>
    </form>
</details>
