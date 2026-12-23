{{-- M47.05 One domain, hosting or the like: its last day, renewing, words for the client, history. Needs what RenewalController::show gives. Added by hand (batch 29). --}}
@php
    use App\Modules\FreeProjects\Support\Fx; use App\Modules\FreeRenewals\Support\Renewals; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $r = $renewal; $manage = Access::allows('service.freelance.renewal.manage'); $prices = $manage || Access::allows('service.freelance.invoice.view');
    $first = $steps->first(fn ($s) => $s->stands());
@endphp
<x-layouts.panel :title="$r->name">
    <p class="mb-2 text-sm"><a href="{{ route('panel.free_renewals.index') }}" class="btn-link !px-0">← {{ __('free_renewals.title') }}</a></p>
    <div class="mb-3 flex max-w-3xl flex-wrap items-start justify-between gap-3">
        <div class="min-w-0"><h1 class="break-all text-xl font-semibold sm:text-2xl">{{ $r->name }}</h1><p class="text-gray-700">{{ $r->kindLabel() }} · @if (Route::has('panel.free_clients.show') && Access::allows('service.freelance.project.view'))<a href="{{ route('panel.free_clients.show', $r->party_id) }}" class="underline">{{ $r->party->name }}</a>@else{{ $r->party->name }}@endif</p></div>
        @if ($manage)<a href="{{ route('panel.free_renewals.edit', $r) }}" class="btn-secondary">{{ __('free_renewals.buttons.edit') }}</a>@endif
    </div>
    @foreach (['form', 'reason'] as $f)@error($f)<p class="alert-error mb-3 max-w-3xl" role="alert">{{ $message }}</p>@enderror @endforeach
    <section class="card mb-4 max-w-3xl"><dl class="space-y-2 text-sm">
        <div class="flex items-center justify-between gap-3"><dt class="text-gray-600">{{ __('free_renewals.fields.ends_on') }}</dt><dd class="text-right"><span class="block text-lg font-semibold tabular-nums">{{ Display::date($r->ends_on) }}</span>@include('free_renewals::partials.left', ['r' => $r])</dd></div>
        <div class="flex justify-between gap-3"><dt class="text-gray-600">{{ __('free_renewals.fields.months') }}</dt><dd>{{ Renewals::length($r->months) }}@if ($r->auto_renew) · {{ __('free_renewals.by_itself') }}@endif</dd></div>
        @if ($r->provider)<div class="flex justify-between gap-3"><dt class="text-gray-600">{{ __('free_renewals.fields.provider') }}</dt><dd>{{ $r->provider }}</dd></div>@endif
        <div class="flex justify-between gap-3"><dt class="text-gray-600">{{ __('free_renewals.fields.payer') }}</dt><dd>{{ __('free_renewals.payers.'.$r->payer) }}</dd></div>
        @if ($r->project)<div class="flex justify-between gap-3"><dt class="text-gray-600">{{ __('free_renewals.fields.project_id') }}</dt><dd><a href="{{ route('panel.free_projects.show', $r->project) }}" class="underline">{{ $r->project->name }}</a></dd></div>@endif
        @if ($manage && $r->cost_minor !== null)<div class="flex justify-between gap-3"><dt class="text-gray-600">{{ __('free_renewals.fields.cost_usual') }}</dt><dd class="tabular-nums">{{ Fx::show($r->cost_minor, $r->cost_currency) }}</dd></div>@endif
        @if ($prices && $r->price_minor !== null)<div class="flex justify-between gap-3"><dt class="text-gray-600">{{ __('free_renewals.fields.price') }}</dt><dd class="tabular-nums">{{ Fx::show($r->price_minor, $r->price_currency) }}</dd></div>@endif
        @if ($r->notes)<div><dt class="text-gray-600">{{ __('free_renewals.fields.notes') }}</dt><dd>{{ $r->notes }}</dd></div>@endif
        @if (! $r->isActive())<div><dt class="text-gray-600">{{ __('free_renewals.states.ended') }}</dt><dd>{{ $r->state_reason ?: '—' }}</dd></div>@endif
    </dl></section>
    @if ($twice)<p class="mb-4 max-w-3xl rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900">{{ __('free_renewals.twice') }} <a href="{{ route('panel.documents.show', $twice) }}" class="underline">{{ $twice->displayTitle() }}</a></p>@endif

    @if ($manage && $r->isActive())
        <section id="renew" class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ __('free_renewals.renew.title') }}</h2>
            <form method="POST" action="{{ route('panel.free_renewals.renew', $r) }}" enctype="multipart/form-data" class="mt-3 space-y-3" novalidate>@csrf<input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
                <div class="grid gap-3 sm:grid-cols-2"><x-form.date name="until" :label="__('free_renewals.fields.until')" :value="$next" required /><x-form.date name="day" :label="__('free_renewals.fields.day')" :value="$today" required /></div>
                @if ($accounts !== [])<div class="grid gap-3 sm:grid-cols-2"><x-form.number name="cost" :label="__('free_renewals.fields.cost')" :value="$r->cost_currency === 'BDT' ? Fx::plain($r->cost_minor) : null" :help="__('free_renewals.renew.cost_help')" /><x-form.select name="account_id" :label="__('free_renewals.fields.account_id')" :options="$accounts" :value="$account" /></div>
                    @if (Route::has('panel.free_wallets.index'))@allowed('service.freelance.wallet.view')<p class="help">{{ __('free_renewals.renew.wallet') }} <a href="{{ route('panel.free_wallets.index') }}" class="underline">{{ __('free_renewals.renew.to_wallets') }}</a></p>@endallowed @endif
                @elseif ($r->payer === 'client')<p class="text-sm text-gray-600">{{ __('free_renewals.renew.client_pays') }}</p>@error('cost')<p class="error" role="alert">{{ $message }}</p>@enderror @endif
                @if ($mayDraft)<label class="flex items-start gap-2"><input type="checkbox" name="draft" value="1" class="mt-0.5 h-5 w-5 rounded border-gray-300 text-emerald-600" @checked(old('draft'))><span>{{ __('free_renewals.renew.draft', ['sum' => Fx::show($r->price_minor, $r->price_currency)]) }}</span></label>@endif
                @error('draft')<p class="error" role="alert">{{ $message }}</p>@enderror
                <x-form.text name="note" :label="__('free_renewals.fields.note')" maxlength="200" />
                @if ($mayPaper)<div><label class="label" for="paper">{{ __('free_renewals.fields.paper') }}</label><input type="file" id="paper" name="paper" class="input" accept="image/*,application/pdf"><p class="help">{{ __('free_renewals.form.paper_help') }}</p>@error('paper')<p class="error" role="alert">{{ $message }}</p>@enderror</div>@endif
                <button type="submit" class="btn-primary w-full justify-center sm:w-auto">{{ __('free_renewals.buttons.renew') }}</button>
            </form></section>
    @endif

    @if ($r->isActive() && $prices)<section class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ __('free_renewals.text.title') }}</h2><p class="text-sm text-gray-600">{{ __('free_renewals.text.help') }}</p>
        @foreach ($texts as $lang => $text)@if ($loop->first)<textarea readonly rows="4" lang="{{ $lang }}" class="input mt-2" aria-label="{{ __('free_renewals.text.title') }}" onclick="this.select()">{{ $text }}</textarea>@else<details class="mt-2 text-sm"><summary class="cursor-pointer text-emerald-800">{{ __('free_renewals.text.other') }}</summary><textarea readonly rows="4" lang="{{ $lang }}" class="input mt-2" aria-label="{{ __('free_renewals.text.title') }}" onclick="this.select()">{{ $text }}</textarea></details>@endif @endforeach
    </section>@endif

    <section id="history" class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ __('free_renewals.history.title') }}</h2>
        @if ($steps->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ __('free_renewals.history.none') }}</p>@else<ul class="mt-1 divide-y divide-gray-100 text-sm">@foreach ($steps as $s)<li class="py-2"><p @class(['font-medium tabular-nums', 'text-gray-400 line-through' => ! $s->stands()])>{{ Display::date($s->from_on) }} → {{ Display::date($s->until_on) }}</p><p class="text-gray-600">{{ implode(' · ', array_filter([__('free_renewals.history.done', ['date' => Display::date($s->done_on)]), $s->creator?->name, $s->note])) }}</p>
            @if ($manage && $s->voucher)<p>{{ __('free_renewals.history.cost') }}: <span @class(['tabular-nums', 'text-gray-400 line-through' => ! $s->costStands()])>{{ Money::show((int) $s->voucher->total_paisa) }}</span> @allowed('core.ledger.expense.view')<a href="{{ route('panel.expenses.show', $s->voucher_id) }}" class="underline">{{ Display::digits($s->voucher->number) }}</a>@endallowed</p>@endif
            @if ($s->invoice && Route::has('panel.free_invoices.show'))@allowed('service.freelance.invoice.view')<p><a href="{{ route('panel.free_invoices.show', $s->invoice) }}" class="underline">{{ __('free_renewals.history.invoice') }}</a></p>@endallowed @endif
            @unless ($s->stands())<p class="text-red-700">{{ __('free_renewals.history.undone') }}: {{ $s->undo_reason }}</p>@endunless
            @if ($mayUndo && $first?->is($s) && $r->ends_on->equalTo($s->until_on))<details class="mt-1" @if ($errors->has('reason')) open @endif><summary class="cursor-pointer text-xs text-red-700">{{ __('free_renewals.buttons.undo') }}</summary><p class="mt-1 text-gray-600">{{ __('free_renewals.history.undo_help') }}</p><form method="POST" action="{{ route('panel.free_renewals.undo', $s) }}" class="mt-2 flex flex-wrap items-end gap-2" novalidate>@csrf<div class="min-w-0 flex-1"><label class="label" for="undo_reason">{{ __('free_renewals.fields.reason') }}</label><input id="undo_reason" name="reason" class="input" maxlength="250" required></div><button type="submit" class="btn-danger">{{ __('free_renewals.buttons.undo') }}</button></form></details>@endif</li>@endforeach</ul>@endif
    </section>

    <p class="mb-4 max-w-3xl text-sm text-gray-600">{{ $notice ? __('free_renewals.reminder.on', ['days' => Display::digits(implode(', ', $days))]) : __('free_renewals.reminder.off') }} {{ __('free_renewals.reminder.client') }} @if ($papersOn){{ __('free_renewals.papers') }}@endif</p>
    @if ($manage)<form method="POST" action="{{ route('panel.free_renewals.end', $r) }}" class="flex max-w-3xl flex-wrap items-end gap-2" novalidate>@csrf<input type="hidden" name="end" value="{{ $r->isActive() ? 1 : 0 }}">@if ($r->isActive())<div class="min-w-0 flex-1"><label class="label" for="end_reason">{{ __('free_renewals.fields.end_reason') }}</label><input id="end_reason" name="reason" class="input" maxlength="250"></div>@endif<button type="submit" class="btn-secondary">{{ __('free_renewals.buttons.'.($r->isActive() ? 'end' : 'reopen')) }}</button></form>@endif
</x-layouts.panel>
