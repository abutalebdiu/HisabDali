{{-- M79.06 One advance: what is left, instalments to come, what came back, and every step on it (/panel/staff_advances/{id}). Needs $advance, $left, $back, $plan, $runs, $room, $own, $accounts, $account, $today, $thisMonth, $key. Added by hand (batch 19). --}}
@php
    use App\Modules\Hr\Support\MonthClose; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $pay = Access::allows('hr.salary.pay');
@endphp
<x-layouts.panel :title="$advance->employee->displayName().' · '.__('staff_advances.label', ['number' => Display::digits($advance->number)])">
    <a href="{{ route('panel.staff_book.show', $advance->employee) }}" class="btn-link !px-0">← {{ $advance->employee->displayName() }}</a>
    <div class="mb-4 mt-1 flex flex-wrap items-center gap-3"><h1 class="text-xl font-semibold sm:text-2xl">{{ __('staff_advances.label', ['number' => Display::digits($advance->number)]) }}</h1>@include('staff_money::partials.state')</div>
    @foreach (['money', 'advance', 'entry_id', 'key'] as $field) @error($field)<p class="card error mb-3 !mt-0" role="alert">{{ $message }}</p>@enderror @endforeach

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            <section class="card">
                <div class="flex flex-wrap gap-8"><div><p class="text-sm text-gray-500">{{ __('staff_advances.fields.amount') }}</p><p class="text-2xl font-bold">{{ Money::show($advance->amount_paisa) }}</p></div>
                    @if ($advance->isGiven())<div><p class="text-sm text-gray-500">{{ __('staff_advances.back') }}</p><p class="text-2xl font-bold">{{ Money::show($back) }}</p></div><div><p class="text-sm text-gray-500">{{ __('staff_advances.left') }}</p><p class="text-2xl font-bold text-amber-700">{{ Money::show($left) }}</p></div>@endif</div>
                <dl class="mt-3 grid gap-x-6 gap-y-3 text-sm sm:grid-cols-[12rem_1fr]">
                    <dt class="text-gray-500">{{ __('staff_advances.fields.employee_id') }}</dt><dd>{{ $advance->employee->displayName() }}</dd>
                    <dt class="text-gray-500">{{ __('staff_advances.fields.instalment') }}</dt><dd>{{ Money::show($advance->instalment_paisa) }}, {{ __('staff_advances.fields.first_month') }} {{ MonthClose::label($advance->first_month) }}</dd>
                    @if ($advance->given_on)<dt class="text-gray-500">{{ __('staff_advances.fields.given_on') }}</dt><dd>{{ Display::date($advance->given_on) }} · {{ $advance->source === 'before' ? __('staff_advances.show.before') : $advance->account?->label() }}</dd>@endif
                    <dt class="text-gray-500">{{ __('staff_advances.fields.reason') }}</dt><dd class="whitespace-pre-line">{{ $advance->reason ?: '—' }}</dd>
                    <dt class="text-gray-500">{{ __('staff_advances.fields.asked_by') }}</dt><dd>{{ $advance->asker?->name ?? '—' }}@if ($advance->by_self), {{ __('staff_advances.show.by_self') }}@endif</dd>
                    @if ($advance->decision_note)<dt class="text-gray-500">{{ __('staff_advances.fields.note') }}</dt><dd>{{ $advance->decision_note }}</dd>@endif
                    @if ($advance->cancel_reason)<dt class="text-gray-500">{{ __('staff_advances.states.cancelled') }}</dt><dd>{{ $advance->cancel_reason }}</dd>@endif
                </dl>
            </section>

            @if ($advance->isAsked())
                <section class="card" aria-labelledby="decide-title"><h2 id="decide-title" class="font-semibold">{{ __('staff_advances.show.decide') }}</h2>
                    @if ($room !== null)<p @class(['mt-1 text-sm', 'text-amber-900' => $advance->amount_paisa > $room])>{{ $room > 0 ? __('staff_advances.help.room', ['amount' => Money::show($room)]) : __('staff_advances.help.room_none') }}</p>@endif
                    @if ($own)<p class="mt-2 text-sm text-gray-600">{{ __('staff_advances.show.own') }}</p>
                    @elseif ($pay)
                        <form method="POST" action="{{ route('panel.staff_advances.approve', $advance) }}" class="mt-3 grid gap-4 sm:grid-cols-2" novalidate>@csrf
                            <x-form.number name="amount" :label="__('staff_advances.fields.amount')" :value="Money::toTaka($advance->amount_paisa)" required />
                            <x-form.select name="account_id" :label="__('staff_advances.fields.account_id')" :options="$accounts" :value="$account" required />
                            @include('funds::partials.pick')
                            <x-form.date name="day" :label="__('staff_advances.fields.day')" :value="$today" :max="$today" required />
                            <x-form.text name="note" :label="__('staff_advances.fields.note')" maxlength="200" />
                            @include('staff_money::partials.plan_fields', ['values' => ['instalment' => Money::toTaka($advance->instalment_paisa), 'first_month' => $advance->first_month]])
                            <div class="sm:col-span-2"><button type="submit" class="btn-primary">{{ __('staff_advances.show.give') }}</button></div>
                        </form>
                        <form method="POST" action="{{ route('panel.staff_advances.refuse', $advance) }}" class="mt-4 flex flex-wrap items-end gap-2 border-t border-gray-100 pt-4" novalidate>@csrf<div class="min-w-[14rem] flex-1"><x-form.text name="reason" :label="__('staff_advances.show.refuse_why')" maxlength="200" required /></div><button type="submit" class="btn-secondary">{{ __('staff_advances.show.refuse') }}</button></form>
                    @endif</section>
            @elseif ($advance->isGiven())
                <section class="card" aria-labelledby="back-title"><h2 id="back-title" class="mb-2 font-semibold">{{ __('staff_advances.show.history') }}</h2>
                    @if ($advance->entries->isEmpty())<p class="text-sm text-gray-600">{{ __('staff_advances.show.no_history') }}</p>
                    @else<table class="table text-sm"><tbody>@foreach ($advance->entries as $entry)
                        <tr @class(['text-gray-500' => ! $entry->live])><td class="whitespace-nowrap">{{ Display::date($entry->day) }}</td><td>{{ $entry->kind === 'salary' ? ($runs[(string) $entry->run_id] ?? '') ?: __('staff_advances.show.from_salary') : __('staff_advances.show.in_money').' · '.$entry->account?->label() }}@unless ($entry->live) ({{ __('staff_advances.show.undone') }}@if ($entry->undone_reason): {{ $entry->undone_reason }}@endif)@endunless</td><td class="whitespace-nowrap text-right font-medium">{{ Money::show($entry->amount_paisa) }}</td>
                            <td class="text-right">@if ($pay && $entry->live && $entry->kind === 'money')<details><summary class="btn-link cursor-pointer">{{ __('staff_advances.show.undo') }}</summary><form method="POST" action="{{ route('panel.staff_advances.undo_back', $advance) }}" class="mt-2 text-left" novalidate>@csrf<input type="hidden" name="entry_id" value="{{ $entry->id }}"><x-form.text name="reason" :id="'undo_'.$entry->id" :label="__('staff_advances.show.undo_why')" maxlength="200" required /><button type="submit" class="btn-secondary mt-2">{{ __('staff_advances.show.undo') }}</button></form></details>@endif</td></tr>
                    @endforeach</tbody></table>@endif</section>
                @if ($pay && $left > 0)
                    <section class="card" aria-labelledby="money-title"><h2 id="money-title" class="mb-3 font-semibold">{{ __('staff_advances.show.pay_back') }}</h2>
                        <form method="POST" action="{{ route('panel.staff_advances.back', $advance) }}" class="grid gap-4 sm:grid-cols-3" novalidate>@csrf<input type="hidden" name="key" value="{{ old('key', $key) }}">
                            <x-form.number name="back_amount" :label="__('staff_advances.fields.amount')" :value="Money::toTaka($left)" required /><x-form.select name="account_id" :label="__('staff_advances.fields.account_id')" :options="$accounts" :value="$account" required /><x-form.date name="back_day" :label="__('staff_advances.fields.day')" :value="$today" :max="$today" required />
                            <div class="sm:col-span-3"><button type="submit" class="btn-primary">{{ __('staff_advances.show.take') }}</button></div></form></section>
                    <section class="card grid gap-6 sm:grid-cols-2">
                        <form method="POST" action="{{ route('panel.staff_advances.put_off', $advance) }}" class="space-y-3" novalidate>@csrf<h2 class="font-semibold">{{ __('staff_advances.show.put_off') }}</h2><p class="help">{{ __('staff_advances.show.put_off_help') }}</p>
                            <x-form.text type="month" name="month" :label="__('staff_advances.fields.month')" :value="array_key_first($plan) ?? $thisMonth" required /><x-form.text name="reason" id="put_off_reason" :label="__('staff_advances.fields.reason')" maxlength="200" required /><button type="submit" class="btn-secondary">{{ __('staff_advances.show.put_off_do') }}</button></form>
                        <form method="POST" action="{{ route('panel.staff_advances.replan', $advance) }}" class="space-y-3" novalidate>@csrf<h2 class="font-semibold">{{ __('staff_advances.show.replan') }}</h2>
                            <x-form.number name="new_instalment" :label="__('staff_advances.fields.instalment')" :value="Money::toTaka($advance->instalment_paisa)" required /><x-form.text name="reason" id="replan_reason" :label="__('staff_advances.fields.reason')" maxlength="200" required /><button type="submit" class="btn-secondary">{{ __('staff_advances.show.replan_do') }}</button></form>
                    </section>
                @endif
                @if ($pay && $back === 0)
                    <section class="card" aria-labelledby="cancel-title"><h2 id="cancel-title" class="font-semibold">{{ __('staff_advances.show.cancel') }}</h2><p class="help">{{ __('staff_advances.show.cancel_help') }}</p>
                        <form method="POST" action="{{ route('panel.staff_advances.cancel', $advance) }}" class="mt-3 flex flex-wrap items-end gap-2" novalidate>@csrf<div class="min-w-[14rem] flex-1"><x-form.text name="reason" id="cancel_reason" :label="__('staff_advances.fields.reason')" maxlength="200" required /></div><button type="submit" class="btn-danger">{{ __('staff_advances.show.cancel_do') }}</button></form></section>
                @endif
            @endif
        </div>
        @if ($advance->isGiven())
            <aside class="space-y-4">
                @if ($plan !== [])<section class="card text-sm" aria-labelledby="plan-title"><h2 id="plan-title" class="mb-2 font-semibold">{{ __('staff_advances.show.plan') }}</h2><dl class="grid grid-cols-2 gap-1">@foreach ($plan as $month => $paisa)<dt class="text-gray-600">{{ MonthClose::label($month) }}</dt><dd class="text-right font-medium">{{ Money::show($paisa) }}</dd>@endforeach</dl><p class="help">{{ __('staff_advances.show.plan_help') }}</p></section>@endif
                @if ($advance->planChanges->isNotEmpty())<section class="card text-sm" aria-labelledby="changes-title"><h2 id="changes-title" class="mb-2 font-semibold">{{ __('staff_advances.show.changes') }}</h2>@foreach ($advance->planChanges as $change)<p class="border-t border-gray-100 py-1.5 first:border-0">{{ $change->kind === 'put_off' ? __('staff_advances.show.was_put_off', ['month' => MonthClose::label($change->month)]) : __('staff_advances.show.was_replanned', ['old' => Money::show($change->old_paisa), 'new' => Money::show($change->new_paisa)]) }}: {{ $change->reason }}<span class="block text-xs text-gray-500">{{ $change->user?->name ?? '—' }}, {{ Display::date($change->created_at->timezone('Asia/Dhaka')) }}</span></p>@endforeach</section>@endif
            </aside>
        @endif
    </div>
</x-layouts.panel>
