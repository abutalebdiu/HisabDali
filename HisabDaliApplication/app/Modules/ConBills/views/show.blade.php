{{-- M45.05 One running bill: what it is worth, giving it to the client, passing it into the books, its money, taking back. Needs what ConBillController::show() gives. Added by hand (batch 28). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $write = Access::allows('service.contractor.bill.create') && $project->isOpen(); $done = $bill->isCertified(); $claimed = $bill->claim_paisa !== ($bill->basis === 'upto' ? $worth['upto'] : $worth['this']);
@endphp
<x-layouts.panel :title="$bill->label()">
    <p class="mb-2 text-sm"><a href="{{ route('panel.con_bills.project', $project) }}" class="btn-link !px-0">← {{ $project->name }}</a></p>
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ $bill->label() }}</h1><p class="text-gray-700">{{ $project->label() }}</p><p class="mt-1 text-sm">@include('con_bills::partials.state')</p></div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('panel.con_bills.print', $bill) }}" class="btn-secondary">{{ __('con_bills.one.print') }}</a>
            @if ($write && $bill->isEditable())<a href="{{ route('panel.con_bills.edit', $bill) }}" class="btn-secondary">{{ __('ui.edit') }}</a>@endif
            @if ($done && $due > 0)@allowed('service.contractor.money.receive')<a href="{{ route('panel.con_bills.money.create', ['project' => $project->getKey(), 'bill' => $bill->getKey()]) }}" class="btn-primary">{{ __('con_bills.take_money') }}</a>@endallowed @endif
        </div>
    </div>
    @error('form')<p class="error mb-3" role="alert">{{ $message }}</p>@enderror

    <section class="card mb-4">
        <dl class="space-y-2 text-sm">
            <div class="flex justify-between gap-3 text-base font-semibold"><dt>{{ __('con_bills.one.'.($done ? 'certified' : 'this')) }}</dt><dd class="tabular-nums">{{ Money::show($worth['this']) }}</dd></div>
            @if ($done && $claimed)<div class="flex justify-between gap-3 text-gray-600"><dt>{{ __('con_bills.one.'.($bill->basis === 'upto' ? 'claimed_upto' : 'claimed')) }}</dt><dd class="tabular-nums">{{ Money::show($bill->claim_paisa) }}</dd></div>@endif
            @if ($worth['before'] > 0)<div class="flex justify-between gap-3 text-gray-600"><dt>{{ __('con_bills.one.before') }}</dt><dd class="tabular-nums">{{ Money::show($worth['before']) }}</dd></div><div class="flex justify-between gap-3 text-gray-600"><dt>{{ __('con_bills.one.upto') }}</dt><dd class="tabular-nums">{{ Money::show($worth['upto']) }}</dd></div>@endif
            @if ($done)
                @foreach (['retention', 'advance', 'other'] as $cut)@if ($bill->{$cut.'_paisa'} > 0)<div class="flex justify-between gap-3"><dt class="text-gray-600">{{ $cut === 'other' ? $bill->other_words : __('con_bills.fields.'.$cut) }}</dt><dd class="tabular-nums">− {{ Money::show($bill->{$cut.'_paisa'}) }}</dd></div>@endif @endforeach
                <div class="flex justify-between gap-3 border-t border-gray-100 pt-2"><dt>{{ __('con_bills.one.payable') }}</dt><dd class="font-semibold tabular-nums">{{ Money::show($bill->payable()) }}</dd></div>
                <div class="flex justify-between gap-3"><dt>{{ __('con_bills.one.due') }}</dt><dd @class(['font-semibold tabular-nums', 'text-amber-800' => $due > 0])>{{ $due > 0 ? Money::show($due) : __('con_bills.paid_off') }}</dd></div>
            @endif
        </dl>
        <p class="mt-3 text-xs text-gray-600">{{ Display::date($bill->billed_on) }}@if ($bill->from_day && $bill->to_day) · {{ __('con_bills.one.period', ['from' => Display::date($bill->from_day), 'to' => Display::date($bill->to_day)]) }}@endif @if ($bill->client_ref) · {{ $bill->client_ref }}@endif @if ($bill->sent_on) · {{ __('con_bills.one.sent_on') }}: {{ Display::date($bill->sent_on) }}@endif @if ($bill->certified_on) · {{ __('con_bills.one.certified_on') }}: {{ Display::date($bill->certified_on) }}@endif</p>
        @if ($bill->note)<p class="mt-1 text-sm">{{ $bill->note }}</p>@endif
        <p class="mt-1 text-xs text-gray-600">{{ __('con_bills.by', ['name' => $bill->creator?->name ?? '—']) }}@if ($bill->voucher) · <a href="{{ route('panel.vouchers.show', $bill->voucher_id) }}" class="underline">{{ __('con_bills.voucher') }} {{ Display::digits($bill->voucher->number) }}</a>@endif</p>
    </section>

    @if ($bill->lines->isNotEmpty())
        <section class="card mb-4"><h2 class="mb-1 font-semibold">{{ __('con_bills.fields.lines') }}</h2>
            <ul class="divide-y divide-gray-100 text-sm">@foreach ($bill->lines as $line)<li class="flex justify-between gap-3 py-2"><span class="min-w-0">{{ $line->what }}<span class="block text-xs text-gray-600">{{ Display::quantity($line->quantity) }} {{ $line->unit }} × {{ Money::show($line->rate_paisa) }}</span></span><span class="shrink-0 tabular-nums">{{ Money::show($line->amount_paisa) }}</span></li>@endforeach</ul></section>
    @endif
    @if ($vat)<p class="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('con_bills.one.vat') }}</p>@endif

    @if ($write && $bill->isDraft())
        <section class="card mb-4"><h2 class="font-semibold">{{ __('con_bills.one.send') }}</h2><p class="help">{{ __('con_bills.one.send_help') }}</p>
            <form method="POST" action="{{ route('panel.con_bills.send', $bill) }}" class="mt-2 flex flex-wrap items-end gap-2" novalidate>@csrf<x-form.date name="sent_on" :label="__('con_bills.fields.sent_on')" :value="$today" :max="$today" required /><button type="submit" class="btn-secondary">{{ __('con_bills.one.send') }}</button></form></section>
    @endif
    @if ($write && $bill->isEditable())
        <section class="card mb-4" id="certify"><h2 class="font-semibold">{{ __('con_bills.one.certify') }}</h2>
            @if ($earlier)<p class="mt-1 text-sm text-gray-700">{{ __('con_bills.one.earlier', ['bill' => $earlier->label()]) }} <a href="{{ route('panel.con_bills.show', $earlier) }}" class="underline">{{ $earlier->label() }}</a></p>
            @else
            <p class="help">{{ __('con_bills.one.certify_help') }}</p>
            <form method="POST" action="{{ route('panel.con_bills.certify', $bill) }}" class="mt-3 max-w-2xl space-y-3" novalidate>@csrf
                <div class="grid gap-3 sm:grid-cols-2">
                    <x-form.number name="this" :label="__('con_bills.one.certify_this')" :help="__('con_bills.one.certify_same', ['amount' => Money::show($worth['this'])])" />
                    <x-form.number name="upto" :label="__('con_bills.one.certify_upto')" />
                    <x-form.number name="retention" :label="__('con_bills.fields.retention')" :help="$project->retention_bp ? __('con_bills.one.retention_help', ['percent' => $project->retentionText(), 'amount' => Money::show($proposal)]) : __('con_bills.one.retention_none')" />
                    @if ($money['advance_left'] > 0)<x-form.number name="advance" :label="__('con_bills.fields.advance')" :help="__('con_bills.one.advance_help', ['amount' => Money::show($money['advance_left'])])" />@endif
                    <x-form.date name="day" :label="__('con_bills.fields.day')" :value="$today" :max="$today" required />
                </div>
                <details class="text-sm" @if (old('other') || $errors->hasAny(['other', 'other_words'])) open @endif><summary class="cursor-pointer text-emerald-800">{{ __('con_bills.fields.other') }}</summary>
                    <div class="mt-2 grid gap-3 sm:grid-cols-2"><x-form.number name="other" :label="__('con_bills.fields.other')" /><x-form.text name="other_words" :label="__('con_bills.fields.other_words')" maxlength="150" /></div></details>
                @if ($errors->has('over_ok') || old('over_ok'))<div class="rounded-lg border border-amber-300 bg-amber-50 p-3"><label class="flex items-start gap-2 text-sm"><input type="checkbox" name="over_ok" value="1" class="mt-1 size-4" @checked(old('over_ok'))>{{ __('con_bills.form.over_ok') }}</label>@error('over_ok')<p class="error">{{ $message }}</p>@enderror</div>@endif
                <button type="submit" class="btn-primary w-full sm:w-auto">{{ __('con_bills.one.certify_save') }}</button>
            </form>
            @endif
        </section>
    @endif

    @if ($done)
        <section class="card mb-4"><h2 class="mb-1 font-semibold">{{ __('con_bills.one.payments') }}</h2>
            @php $paid = $bill->payments->sortBy(fn ($p) => $p->entry->day->toDateString()); @endphp
            @if ($paid->isEmpty())<p class="text-sm text-gray-600">{{ __('con_bills.one.no_payments') }}</p>
            @else<ul class="divide-y divide-gray-100 text-sm">@foreach ($paid as $payment)<li><a href="{{ route('panel.con_bills.money.show', $payment->entry_id) }}" @class(['flex justify-between gap-3 py-2 hover:underline', 'text-gray-500 line-through' => ! $payment->entry->stands()])><span>{{ Display::date($payment->entry->day) }}</span><span class="tabular-nums">{{ Money::show($payment->amount_paisa) }}</span></a></li>@endforeach</ul>@endif
        </section>
        @allowed('service.contractor.money.manage')@include('con_bills::partials.take_back', ['action' => route('panel.con_bills.reverse', $bill), 'title' => __('con_bills.one.take_back'), 'help' => __('con_bills.one.take_back_help'), 'id' => 'bill_back'])@endallowed
    @elseif ($bill->isEditable() && Access::allows('service.contractor.bill.create'))
        @include('con_bills::partials.take_back', ['action' => route('panel.con_bills.cancel', $bill), 'title' => __('con_bills.one.cancel'), 'help' => __('con_bills.one.cancel_help'), 'id' => 'bill_cancel'])
    @endif
</x-layouts.panel>
