{{-- M77.02 One bill: its tests, its money and every step on it. The name of the patient only for who may see names while the gate is open. Needs what DiagBillController::show gives. Added by hand (batch 45). --}}
@php use App\Modules\DiagBills\Models\DiagBillMoney; use App\Modules\Ledger\Support\Money; use App\Support\Display; $live = $bill->isOpen(); $on = $bill->lines->filter->isOn(); @endphp
<x-layouts.panel :title="$bill->label()">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $bill->label() }}</h1>
    <p class="mb-3 text-sm text-gray-600">{{ implode(' · ', array_filter([Display::date($bill->day), $bill->writer ? __('diag_bills.show.by', ['name' => $bill->writer->name]) : null, $doctor ? __('diag_bills.show.doctor', ['name' => $doctor]) : null])) }}</p>
    @include('diag_bills::partials.nav')
    @unless ($live)<p class="alert-error mb-3 max-w-2xl">{{ __('diag_bills.show.cancelled', ['why' => __('diag_bills.cancel_why.'.$bill->cancel_why)]) }}</p>@endunless
    <div class="max-w-2xl space-y-4">
        @if ($name)<p class="card font-medium">{{ $name }}</p>@endif
        <section class="card">
            <ul class="divide-y divide-gray-100">@foreach ($bill->lines as $line)
                <li class="py-2"><div class="flex justify-between gap-3"><span @class(['min-w-0 break-words', 'text-gray-400 line-through' => ! $line->isOn()])>{{ $line->name }}</span><span @class(['shrink-0 tabular-nums', 'text-gray-400 line-through' => ! $line->isOn()])>{{ $line->price_paisa === 0 ? __('diag_tests.prices.free') : Money::show($line->price_paisa) }}</span></div>
                    @if ($line->isOn() && $line->ready_at)<span class="text-sm text-emerald-800">{{ __('diag_bills.show.'.($line->handed_at ? 'handed' : 'ready')) }}</span>@elseif (! $line->isOn() && $live)<span class="text-sm text-gray-600">{{ __('diag_bills.show.dropped') }}</span>@endif
                    @if ($manage && $line->isOn() && ! $line->ready_at && $on->count() > 1) @php $back = max(0, $sums['paid'] - $sums['net'] + $line->net()); @endphp
                        <details><summary class="cursor-pointer text-sm text-red-700">{{ __('diag_bills.buttons.drop') }}</summary><form method="POST" action="{{ route('panel.diag_bills.drop', [$bill, $line]) }}" class="mt-2 space-y-2 rounded-lg bg-gray-50 p-3 text-sm">@csrf<p>{{ $back > 0 ? __('diag_bills.show.drop_back', ['sum' => Money::show($back)]) : __('diag_bills.show.drop_help') }}</p>
                            @if ($back > 0)@include('diag_bills::partials.back', ['words' => __('diag_bills.fields.account_back')])@else<input type="hidden" name="form_key" value="{{ $key }}">@endif<button type="submit" class="btn-danger">{{ __('diag_bills.buttons.drop') }}</button></form></details>@endif
                </li>@endforeach</ul>
            <dl class="mt-2 grid grid-cols-[1fr_auto] gap-x-4 gap-y-1 border-t border-gray-200 pt-2">
                @if ($sums['less'] > 0)<dt class="text-gray-600">{{ __('diag_bills.sums.gross') }}</dt><dd class="text-right tabular-nums">{{ Money::show($sums['gross']) }}</dd><dt class="text-gray-600">{{ __('diag_bills.sums.less') }} ({{ __('diag_bills.less_why.'.$bill->less_why) }})</dt><dd class="text-right tabular-nums">{{ Money::show($sums['less']) }}</dd>@endif
                <dt class="font-semibold">{{ __('diag_bills.sums.net') }}</dt><dd class="text-right font-semibold tabular-nums">{{ Money::show($sums['net']) }}</dd>
                <dt class="text-gray-600">{{ __('diag_bills.sums.paid') }}</dt><dd class="text-right tabular-nums">{{ Money::show($sums['paid']) }}</dd>
                @if ($sums['owed'] > 0)<dt class="text-lg font-bold text-amber-800">{{ __('diag_bills.sums.owed') }}</dt><dd class="text-right text-lg font-bold tabular-nums text-amber-800">{{ Money::show($sums['owed']) }}</dd>@endif
                @if ($sums['over'] > 0)<dt class="font-bold text-red-700">{{ __('diag_bills.sums.over') }}</dt><dd class="text-right font-bold tabular-nums text-red-700">{{ Money::show($sums['over']) }}</dd>@endif
            </dl>
            @if ($live && $bill->ready_by)<p class="mt-2 text-sm text-gray-600">{{ __('diag_bills.show.ready_by', ['at' => Display::date($bill->ready_by->timezone('Asia/Dhaka')).', '.Display::digits($bill->ready_by->timezone('Asia/Dhaka')->format('h:i A'))]) }}</p>@endif
        </section>

        @if ($record && $live && $sums['owed'] > 0)
            <form method="POST" action="{{ route('panel.diag_bills.take', $bill) }}" class="card space-y-3" id="take" novalidate>@csrf<h2 class="font-semibold">{{ __('diag_bills.show.take') }}</h2><input type="hidden" name="form_key" value="{{ $key }}">
                <x-form.number name="paid" :label="__('diag_bills.fields.paid')" :value="Money::toTaka($sums['owed'])" class="text-lg" />
                <x-form.select name="account_id" :label="__('diag_bills.fields.account_id')" :options="$accounts" :value="$account" />
                <details @if ($errors->has('day')) open @endif><summary class="cursor-pointer text-sm text-emerald-800">{{ __('diag_bills.show.other_day') }}</summary><div class="mt-2"><x-form.date name="day" :label="__('diag_bills.fields.money_day')" :value="$today" :max="$today" /></div></details>
                <button type="submit" class="btn-primary w-full justify-center py-3 text-lg">{{ __('diag_bills.buttons.take') }}</button></form>
        @endif
        @if ($manage && $sums['over'] > 0)<form method="POST" action="{{ route('panel.diag_bills.back', $bill) }}" class="card space-y-3">@csrf<h2 class="font-semibold">{{ __('diag_bills.show.over', ['sum' => Money::show($sums['over'])]) }}</h2>@include('diag_bills::partials.back', ['words' => __('diag_bills.fields.account_back')])<button type="submit" class="btn-primary">{{ __('diag_bills.buttons.back') }}</button></form>@endif

        <p class="flex flex-wrap gap-2"><a href="{{ route('panel.diag_bills.print', $bill) }}" class="btn-primary">{{ __('diag_bills.buttons.print') }}</a><a href="{{ route('panel.diag_bills.print', [$bill, 'paper' => 'thermal80']) }}" class="btn-secondary">{{ __('diag_bills.buttons.print_small') }}</a>@if ($record)<a href="{{ route('panel.diag_bills.create') }}" class="btn-secondary">+ {{ __('diag_bills.buttons.new') }}</a>@endif</p>
        @if ($live)@includeIf('diag_ready::partials.of_bill')@endif

        @if ($bill->money->isNotEmpty())<section class="card text-sm"><h2 class="text-base font-semibold">{{ __('diag_bills.show.money') }}</h2>
            <ul class="divide-y divide-gray-100">@foreach ($bill->money as $m)<li class="py-2"><div class="flex justify-between gap-3"><span><span class="block font-medium">{{ __('diag_bills.money.'.$m->kind) }}</span><span class="block text-gray-600">{{ implode(' · ', array_filter([$m->receiptLabel(), Display::date($m->day), $m->account?->label(), $m->writer?->name])) }}</span>@unless ($m->stands())<span class="block text-red-700">{{ __('diag_bills.money.undone') }}</span>@endunless</span><span @class(['shrink-0 font-semibold tabular-nums', 'text-gray-400 line-through' => ! $m->stands()])>{{ Money::signed($m->signed()) }}</span></div>
                @if ($mayUndo && $m->stands())<details @if ($errors->has('reason')) open @endif><summary class="cursor-pointer text-red-700">{{ __('diag_bills.buttons.undo') }}</summary><form method="POST" action="{{ route('panel.diag_bills.undo', [$bill, $m]) }}" class="mt-2 flex flex-wrap items-end gap-2">@csrf<label class="min-w-0 flex-1"><span class="label">{{ __('diag_bills.fields.reason') }}</span><select name="reason" class="input">@foreach (__('diag_bills.undo_why') as $k => $words)<option value="{{ $k }}">{{ $words }}</option>@endforeach</select></label><button type="submit" class="btn-danger">{{ __('diag_bills.buttons.undo') }}</button></form><p class="help">{{ __('diag_bills.show.undo_'.($m->kind === DiagBillMoney::IN ? 'in' : 'back')) }}</p></details>@endif</li>@endforeach</ul></section>@endif

        @if ($live && $record && $less > 0 && $sums['gross'] > 0)
            <details class="card" @if ($errors->hasAny(['less', 'less_why'])) open @endif><summary class="cursor-pointer font-medium text-emerald-800">{{ __('diag_bills.show.less') }}</summary><form method="POST" action="{{ route('panel.diag_bills.less', $bill) }}" class="mt-3 space-y-3" novalidate>@csrf
                <x-form.number name="less" :label="__('diag_bills.fields.less_all')" :value="Money::toTaka($sums['less'])" :help="__('diag_bills.show.less_help')" />
                <x-form.select name="less_why" :label="__('diag_bills.fields.less_why')" :options="__('diag_bills.less_why')" :value="$bill->less_why" />
                @if ($manage && $sums['paid'] > 0)@include('diag_bills::partials.back', ['words' => __('diag_bills.show.less_back'), 'accounts' => ['' => __('diag_bills.show.less_no_back')] + $accounts, 'account' => ''])@else<input type="hidden" name="form_key" value="{{ $key }}">@endif
                <button type="submit" class="btn-secondary">{{ __('diag_bills.buttons.less') }}</button></form></details>
        @endif
        @if ($live)<section class="card">@include('coop_savings::partials.copy', ['text' => $text, 'id' => 'bill_text'])<p class="help mt-2">{{ __('diag_bills.show.text_help') }}</p></section>@endif
        @if ($live && $manage)
            <details class="card" @if ($errors->has('why')) open @endif><summary class="cursor-pointer text-sm text-red-700">{{ __('diag_bills.buttons.cancel') }}</summary>
                @if ($ready)<p class="mt-2 text-sm">{{ __('diag_bills.errors.ready') }}</p>@else
                <form method="POST" action="{{ route('panel.diag_bills.cancel', $bill) }}" class="mt-2 space-y-3">@csrf<p class="text-sm">{{ $sums['paid'] > 0 ? __('diag_bills.show.cancel_back', ['sum' => Money::show($sums['paid'])]) : __('diag_bills.show.cancel_help') }}</p>
                    <x-form.select name="why" :label="__('diag_bills.fields.reason')" :options="__('diag_bills.cancel_why')" required />
                    @if ($sums['paid'] > 0)@include('diag_bills::partials.back', ['words' => __('diag_bills.fields.account_back')])@else<input type="hidden" name="form_key" value="{{ $key }}">@endif
                    <button type="submit" class="btn-danger">{{ __('diag_bills.buttons.cancel') }}</button></form>@endif</details>
        @endif
        <p class="text-xs text-gray-600">{{ __('diag_bills.cash_basis') }}</p>
    </div>
</x-layouts.panel>
