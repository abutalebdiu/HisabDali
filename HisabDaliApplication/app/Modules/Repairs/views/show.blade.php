{{-- M63.03 One ticket: what, where it is, the price and the yes, the money, parts, papers. Needs what RepairController::show gives. Added by hand (batch 38). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $take = Access::allows('commerce.phone_shop.repair.create'); $manage = Access::allows('commerce.phone_shop.repair.manage'); $row = 'flex justify-between gap-3'; $open = $ticket->isOpen(); $working = in_array($ticket->state, ['planned', 'active'], true); $over = $open ? 0 : $money['over'];
@endphp
<x-layouts.panel :title="__('repairs.one', ['n' => $ticket->number()])">
    <a href="{{ route('panel.repairs.index') }}" class="btn-link !px-0">← {{ __('repairs.title') }}</a>
    <div class="mb-4 flex max-w-3xl flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('repairs.one', ['n' => $ticket->number()]) }} · {{ $ticket->name() }}</h1>
            @if ($working)<p @class(['font-medium text-rose-700' => $ticket->isLate(), 'text-gray-700' => ! $ticket->isLate()])>{{ $ticket->due_on ? __('repairs.due_day', ['day' => Display::date($ticket->due_on)]) : __('repairs.no_day') }}</p>@elseif ($ticket->state === 'ready' && $ticket->waits() > 0)<p class="text-gray-700">{{ __('repairs.waits', ['n' => Display::number($ticket->waits())]) }}</p>@endif
            <p class="text-sm text-gray-600">{{ $ticket->code() }}</p></div>
        @include('repairs::partials.state')
    </div>
    <div class="max-w-3xl space-y-4">
        @if ($ticket->cancel_reason)<p class="card text-sm">{{ __('repairs.show.why', ['reason' => $ticket->cancel_reason]) }}</p>@endif
        <div class="flex flex-wrap gap-2">
            @if ($take && $ticket->state === 'ready')<a href="{{ route('panel.repairs.give', $ticket) }}" class="btn-primary">{{ __('repairs.show.give') }}</a>@endif
            @if ($open && Access::allows('commerce.phone_shop.repair.work'))<a href="{{ route('panel.repair_work.show', $ticket) }}" class="btn-secondary">{{ __('repairs.show.work') }}</a>@endif
            <a href="{{ route('panel.repairs.slip', $ticket) }}" class="btn-secondary">{{ __('repairs.show.slip') }}</a>
            @if ($open)<a href="{{ route('panel.repairs.tag', $ticket) }}" class="btn-secondary">{{ __('repairs.show.tag') }}</a>@endif
            @if ($take && $open)<a href="{{ route('panel.repairs.edit', $ticket) }}" class="btn-secondary">{{ __('repairs.show.change') }}</a>@endif
            @if ($take && $ticket->state === 'delivered')<a href="{{ route('panel.repairs.create', ['again' => $ticket->getKey()]) }}" class="btn-secondary">{{ __('repairs.show.again') }}</a>@endif
        </div>

        <section class="card">@include('repairs::partials.thing')
            @if ($ticket->imei)<p class="text-sm text-gray-700">{{ __('repairs.slip.number') }}: {{ $ticket->imei }}</p>@endif
            @if ($known)<p class="mt-2 rounded-lg bg-sky-50 px-3 py-2 text-sm">{{ __('repairs.show.'.($known['sold'] ? 'known' : 'known_not_sold')) }} {{ $known['until'] ? __('repairs.show.runs', ['day' => $known['until'], 'by' => __('repairs.show.by.'.$known['by'])]) : __('repairs.show.runs_not') }}
                @if ($known['claim'])<a href="{{ $known['claim'] }}" class="underline">{{ __('repairs.show.claim') }}</a>@endif @if ($known['look'])<a href="{{ $known['look'] }}" class="underline">{{ __('repairs.show.number') }}</a>@endif</p>@endif
            @if ($ticket->worker_name)<p class="text-sm text-gray-700">{{ __('repairs.fields.worker') }}: {{ $ticket->worker_name }}</p>@endif
            @if ($ticket->earlier)<p class="text-sm"><a href="{{ route('panel.repairs.show', $ticket->earlier) }}" class="underline">{{ __('repairs.show.earlier', ['n' => $ticket->earlier->number()]) }}</a>@if ($ticket->free) · {{ __('repairs.no_charge') }}@endif</p>@endif
            @foreach ($ticket->getRelation('again') as $one)<p class="text-sm"><a href="{{ route('panel.repairs.show', $one) }}" class="underline">{{ __('repairs.show.later', ['n' => $one->number()]) }}</a></p>@endforeach
            @if ($ticket->warranty_until)<p @class(['text-sm', 'text-emerald-800' => $covered, 'text-gray-600' => ! $covered])>{{ __('repairs.show.warranty_until', ['day' => Display::date($ticket->warranty_until)]) }}</p>@endif
        </section>

        <section class="card space-y-1">
            <p class="{{ $row }} text-base font-semibold"><span>{{ __($money['billed'] ? 'repairs.show.total' : 'repairs.show.price') }}</span><span>{{ $money['billed'] ? Money::show($money['total']) : ($ticket->price_paisa === null ? __('repairs.show.after_look') : ($ticket->price_paisa === 0 ? __('repairs.no_charge') : Money::show($ticket->price_paisa))) }}</span></p>
            @if ($ticket->agreed_on)<p class="text-sm text-gray-700">{{ __('repairs.show.agreed', ['how' => __('repairs.how.'.$ticket->agreed_how), 'day' => Display::date($ticket->agreed_on)]) }}</p>@elseif ($waits && $working)<p class="text-sm text-amber-900">{{ __('repairs.show.waits_yes') }}</p>@endif
            <p class="{{ $row }}"><span>{{ __('repairs.show.paid') }}</span><span>{{ Money::show($money['paid']) }}</span></p>
            @if ($money['due'] > 0 || $over > 0)<p class="{{ $row }} font-semibold"><span>{{ __($over > 0 ? 'repairs.show.over' : 'repairs.show.due') }}</span><span>{{ Money::show($over > 0 ? $over : $money['due']) }}</span></p>@endif
        </section>

        @if ($take && $working)
            @if ($waits && $ticket->price_paisa !== null)
                <form method="POST" action="{{ route('panel.repairs.yes', $ticket) }}" class="card" novalidate>@csrf<h2 class="font-semibold">{{ __('repairs.show.yes_title') }}</h2>
                    <div class="mt-2 grid gap-3 sm:grid-cols-2"><x-form.date name="agreed_on" :label="__('repairs.fields.agreed_on')" :value="now('Asia/Dhaka')->toDateString()" />
                        <fieldset><legend class="label">{{ __('repairs.fields.agreed_how') }}</legend>@foreach (['phone', 'shop'] as $how)<label class="mr-4 inline-flex items-center gap-2 py-2"><input type="radio" name="agreed_how" value="{{ $how }}" @checked(old('agreed_how', 'phone') === $how)> {{ __('repairs.how.'.$how) }}</label>@endforeach @error('agreed_how')<p class="error">{{ $message }}</p>@enderror</fieldset></div>
                    <button type="submit" name="yes" value="1" class="btn-primary mt-3">{{ __('repairs.show.yes') }}</button>
                    <div class="mt-3 flex items-end gap-2 border-t border-gray-100 pt-3"><div class="min-w-0 flex-1"><x-form.text name="why" :label="__('repairs.show.why_no')" maxlength="200" /></div><button type="submit" name="yes" value="0" class="btn-secondary">{{ __('repairs.show.no') }}</button></div></form>
            @endif
            <details class="card" @if ($ticket->price_paisa === null || $errors->has('price')) open @endif><summary class="cursor-pointer font-semibold">{{ __('repairs.show.tell_price') }}</summary>
                <form method="POST" action="{{ route('panel.repairs.price', $ticket) }}" class="mt-2" novalidate>@csrf<x-form.number name="price" :label="__('repairs.fields.price')" :help="$ticket->price_paisa === null ? null : __('repairs.show.tell_help')" /><button type="submit" class="btn-primary mt-3">{{ __('repairs.show.tell_save') }}</button></form></details>
        @endif
        @if ($take && ! ($open && $ticket->failed()) && $ticket->state !== 'cancelled' && ($money['due'] > 0 || ($open && $ticket->price_paisa === null)))
            <form method="POST" action="{{ route('panel.repairs.pay', $ticket) }}" class="card" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}">
                <h2 class="font-semibold">{{ __('repairs.show.pay') }}</h2>
                <div class="mt-2 grid grid-cols-2 gap-3"><x-form.number name="paid" :label="__('repairs.fields.paid')" /><x-form.select name="account_id" :label="__('repairs.fields.account_id')" :options="$accounts" :value="$cash" /></div>
                <button type="submit" class="btn-primary mt-3">{{ __('repairs.show.pay_save') }}</button></form>
        @endif
        @if ($manage && $over > 0)
            <form method="POST" action="{{ route('panel.repairs.settle', $ticket) }}" class="card" novalidate>@csrf
                <h2 class="font-semibold">{{ __('repairs.show.over_title') }}: {{ Money::show($over) }}</h2>
                <div class="mt-2"><x-form.select name="account_id" id="back_account" :label="__('repairs.fields.account_id')" :options="$accounts" :value="$cash" /></div>
                <div class="mt-3 flex flex-wrap gap-2"><button type="submit" name="rest" value="back" class="btn-primary">{{ __('repairs.show.back_save') }}</button><button type="submit" name="rest" value="keep" class="btn-secondary">{{ __('repairs.show.keep_save') }}</button></div></form>
        @endif

        @if ($ticket->parts->isNotEmpty())<section class="card text-sm"><h2 class="font-semibold">{{ __('repairs.show.parts') }}</h2><ul class="mt-1 divide-y divide-gray-100">@foreach ($ticket->parts as $part)<li class="{{ $row }} py-2"><span>{{ $part->name }} × {{ $part->qtyText() }}</span><span>{{ $part->rate_paisa === null ? '' : Money::show($part->rate_paisa) }}</span></li>@endforeach</ul>@if ($open)<p class="help">{{ __('repairs.show.parts_help') }}</p>@endif</section>@endif

        @if ($ticket->bills->isNotEmpty() || $papers->isNotEmpty())
            <section class="card text-sm"><h2 class="font-semibold">{{ __('repairs.show.papers') }}</h2><ul class="mt-2 divide-y divide-gray-100">
                @foreach ($ticket->bills as $bill)<li class="py-2"><p class="{{ $row }}"><span>{{ Display::date($bill->given_on) }} · {{ __('repairs.show.bill') }}@unless ($bill->stands()) ({{ __('repairs.show.gone') }})@endunless</span><span>{{ Money::show((int) ($bill->voucher?->total_paisa ?? 0)) }}</span></p>
                    @if ($bill->stands())<div class="flex flex-wrap items-center gap-3"><a href="{{ route('panel.repairs.receipt', $bill) }}" class="btn-link !px-0">{{ __('repairs.show.receipt') }}</a>
                        @if ($manage)<details><summary class="cursor-pointer text-gray-600">{{ __('repairs.show.undo') }}</summary><form method="POST" action="{{ route('panel.repairs.undo', $bill) }}" class="mt-2 flex gap-2">@csrf<input type="text" name="reason" maxlength="200" class="input" placeholder="{{ __('repairs.fields.reason') }}" aria-label="{{ __('repairs.fields.reason') }}"><button type="submit" class="btn-secondary shrink-0">{{ __('repairs.show.undo') }}</button></form></details>@endif</div>@endif</li>@endforeach
                @foreach ($papers as $paper)<li class="{{ $row }} py-2"><span>{{ Display::date($paper->voucher_date) }} · {{ __($paper->voucher_type === 'collection' ? 'repairs.show.money_in' : 'repairs.show.money_back') }}@if ($paper->status !== 'posted') ({{ __('repairs.show.gone') }})@endif</span><span>{{ $paper->voucher_type === 'collection' ? '' : '- ' }}{{ Money::show((int) $paper->total_paisa) }}</span></li>@endforeach
            </ul></section>
        @endif
        @include('repairs::partials.moves')

        <section class="card text-sm"><h2 class="font-semibold">{{ __('repairs.show.text') }}</h2><p class="mt-2 select-all whitespace-pre-line rounded-lg bg-gray-50 px-3 py-2">{{ $text }}</p>
            @include('repair_sms::partials.consent')
            @if ($ticket->notes)<p class="mt-2 whitespace-pre-line">{{ $ticket->notes }}</p>@endif
            @if ($ticket->creator)<p class="mt-2 text-gray-600">{{ __('repairs.show.by_whom', ['name' => $ticket->creator->name, 'day' => Display::date($ticket->taken_on)]) }}</p>@endif
            @if (Access::allows('core.party.party.view'))<p class="mt-2"><a href="{{ route('panel.parties.show', $ticket->party_id) }}" class="btn-link !px-0">{{ __('repairs.show.customer') }}</a></p>@endif</section>
        @if ($manage && $open)<p><a href="{{ route('panel.repairs.cancel', $ticket) }}" class="btn-link !px-0 text-rose-700">{{ __('repairs.cancel.title') }}</a></p>@endif
    </div>
</x-layouts.panel>
