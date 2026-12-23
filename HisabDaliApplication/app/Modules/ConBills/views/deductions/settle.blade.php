{{-- M45.05 Rows of VAT or tax that stand apart are used or given up (/panel/con_bills/deductions/settle?kind=vat|tax). Needs what ConBillReportController::settleForm() gives. Added by hand (batch 28). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $ticked = (array) old('ids', []); @endphp
<x-layouts.panel :title="__('con_bills.deduction.settle')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.con_bills.deductions') }}" class="btn-link !px-0">← {{ __('con_bills.deduction.title') }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('con_bills.deduction.settle') }}: {{ __('con_bills.deduction.'.$kind.'_short') }}</h1>
    <p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('con_bills.deduction.settle_help') }}</p>
    @include('con_bills::partials.undecided')
    @if ($rows->isEmpty())<p class="card text-gray-600">{{ __('con_bills.deduction.settle_none') }}</p>
    @else
    <form method="POST" action="{{ route('panel.con_bills.deductions.settle') }}" class="max-w-3xl space-y-4" novalidate>@csrf <input type="hidden" name="form_key" value="{{ $key }}"><input type="hidden" name="kind" value="{{ $kind }}">
        @foreach (['form', 'form_key', 'ids'] as $box)@error($box)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
        <ul class="card divide-y divide-gray-100 !p-0">@foreach ($rows as $row)<li><label class="flex items-start gap-3 px-4 py-3 text-sm"><input type="checkbox" name="ids[]" value="{{ $row->getKey() }}" class="mt-1 size-5" @checked(in_array((string) $row->getKey(), $ticked, true))><span class="min-w-0 flex-1">{{ $row->project->name }}<span class="block text-xs text-gray-600">{{ Display::date($row->entry->day) }} · {{ __('con_bills.deduction.'.($row->hasPaper() ? 'got' : 'missing')) }} {{ $row->paper_no }}</span></span><span class="shrink-0 font-semibold tabular-nums">{{ Money::show($row->amount_paisa) }}</span></label></li>@endforeach</ul>
        <section class="card space-y-3">
            <fieldset><legend class="label">{{ __('con_bills.fields.to') }}</legend>@foreach ($owner ? ['cost', 'owner'] : ['cost'] as $to)<label class="flex items-center gap-2 py-1 text-sm"><input type="radio" name="to" value="{{ $to }}" class="size-4 text-emerald-600" @checked(old('to', $owner ? null : 'cost') === $to)>{{ __('con_bills.deduction.to.'.$to) }}</label>@endforeach @error('to')<p class="error">{{ $message }}</p>@enderror</fieldset>
            <div class="grid gap-3 sm:grid-cols-2"><x-form.date name="day" :label="__('con_bills.fields.day')" :value="$today" :max="$today" required /><x-form.text name="words" :label="__('con_bills.fields.words')" maxlength="150" /></div>
        </section>
        <button type="submit" class="btn-primary w-full sm:w-auto">{{ __('con_bills.deduction.settle_save') }}</button>
    </form>
    @endif
</x-layouts.panel>
