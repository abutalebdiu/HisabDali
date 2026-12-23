{{-- M45.03 Advances of one worker: given, taken off wages, come back; the forms. Needs $worker, $employee, $advance, $advances, $projects, $everySite, $accounts, $account, $today, $formKey, $mayUndo. Added by hand (batch 29). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; $pay = Access::allows('service.contractor.labour.pay'); $bad = $errors->hasAny(['amount', 'account_id', 'day', 'project_id']); @endphp
@if ($employee)
    @if ($pay)<p id="advances" class="card mb-4 max-w-3xl text-sm text-gray-600">{{ __('con_labour.advance.employee') }}</p>@endif
@elseif ($pay || $advances->isNotEmpty())
<section id="advances" class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ __('con_labour.advance.title') }}</h2>
    <p class="mt-1 text-sm text-gray-600">{{ __('con_labour.advance.help') }}</p>
    @if ($pay)
        @foreach (['advance' => ! $worker->isArchived(), 'advance_back' => $advance > 0] as $way => $can) @continue(! $can) @php $open = $bad && old('way') === $way; @endphp
            <details class="mt-2" @if ($open) open @endif><summary class="cursor-pointer py-1 font-medium text-emerald-800">{{ __('con_labour.advance.'.$way) }}</summary>
                <form method="POST" action="{{ route('panel.con_labour.worker.'.$way, $worker) }}" class="mt-2 grid gap-3 sm:grid-cols-2" novalidate>@csrf
                    <input type="hidden" name="form_key" value="{{ $open ? old('form_key', $formKey) : $formKey }}"><input type="hidden" name="way" value="{{ $way }}">
                    <x-form.number name="amount" :id="$way.'_amount'" :label="__('con_labour.fields.amount')" required />
                    <x-form.select name="account_id" :id="$way.'_account'" :label="__('con_labour.advance.'.$way.'_account')" :options="$accounts" :value="$account" required />
                    <x-form.date name="day" :id="$way.'_day'" :label="__('con_labour.fields.day')" :value="$today" required />
                    @if ($way === 'advance' && $projects !== [])<x-form.select name="project_id" id="advance_project" :label="__('con_labour.advance.for_site')" :options="($everySite ? ['' => __('con_labour.advance.no_site')] : []) + $projects" :value="$everySite ? '' : array_key_first($projects)" />@endif
                    <div class="sm:col-span-2"><x-form.text name="note" :id="$way.'_note'" :label="__('con_labour.fields.note')" maxlength="120" /></div>
                    <div class="sm:col-span-2"><button type="submit" class="btn-primary">{{ __('con_labour.advance.'.$way.'_press') }}</button></div>
                </form></details>
        @endforeach
    @endif
    @if ($advances->isNotEmpty())
        <ul class="mt-2 divide-y divide-gray-100 text-sm">@foreach ($advances as $a)
            <li class="py-2"><div class="flex justify-between gap-3"><span>{{ Display::date($a->day) }} · {{ __('con_labour.advance.kinds.'.$a->kind) }}@if ($a->project && isset($sites[(string) $a->project->operation_id])) · {{ $a->project->name }}@endif<span class="block text-gray-600">{{ implode(' · ', array_filter([$a->account?->label(), $a->note])) }}</span>@if ($a->isUndone())<span class="block text-red-700">{{ __('con_labour.workers.undone') }}: {{ $a->undone_reason }}</span>@endif</span><span @class(['shrink-0 tabular-nums', 'line-through text-gray-400' => $a->isUndone()])>{{ Money::show($a->amount_paisa) }}</span></div>
                @if ($mayUndo && ! $a->isUndone())<details class="mt-1"><summary class="cursor-pointer text-xs text-red-700">{{ __('con_labour.buttons.undo') }}</summary><form method="POST" action="{{ route('panel.con_labour.advance.undo', $a) }}" class="mt-2 flex flex-wrap items-end gap-2" novalidate>@csrf<div class="min-w-0 flex-1"><label class="label" for="undo_{{ $a->getKey() }}">{{ __('con_labour.fields.reason') }}</label><input id="undo_{{ $a->getKey() }}" name="reason" class="input" maxlength="250" required></div><button type="submit" class="btn-danger">{{ __('con_labour.buttons.undo') }}</button></form></details>@endif</li>
        @endforeach</ul>
        {{-- With wages paid in money the words stand under those. --}}
        @if ($payments->isEmpty())@error('reason')<p class="error" role="alert">{{ $message }}</p>@enderror @endif
    @endif
</section>
@endif
