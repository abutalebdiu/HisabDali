{{-- M43.05 One claim (/panel/laundry_claims/{id}): what happened, what is proposed, what was agreed and paid. Needs $claim, $bill, $work, $owes, $manages, $accounts, $cash, $key. Added by hand (batch 27). --}}
@php
    use App\Modules\LaundryClaims\Models\LaundryClaim; use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $when = fn ($at) => Display::digits($at->setTimezone('Asia/Dhaka')->format('d-m-Y H:i')); $paid = $claim->paid(); $left = $claim->left();
    $decides = $manages && $paid === 0 && ($claim->isOpen() || ($claim->state === LaundryClaim::SETTLED && $claim->agreed_paisa === 0));
@endphp
<x-layouts.panel :title="__('laundry_claims.claim', ['no' => $claim->number()])">
    <p class="mb-2 text-sm"><a href="{{ route('panel.laundry_claims.index') }}" class="btn-link !px-0">← {{ __('laundry_claims.title') }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $claim->what() }}</h1>
    <p class="mb-4 text-gray-700">{{ $claim->order->name() }} · <span class="rounded-full bg-gray-100 px-2 py-0.5 text-sm">{{ __('laundry_claims.states.'.$claim->state) }}</span></p>

    <section class="card mb-4 max-w-3xl">
        <p class="font-medium">{{ __('laundry_claims.kinds.'.$claim->kind) }}</p>
        <p class="text-sm text-gray-600">{{ __('laundry_claims.show.seen', ['date' => Display::date($claim->seen_on)]) }}</p>
        @if (filled($claim->note))<p class="mt-1 whitespace-pre-line text-sm">{{ $claim->note }}</p>@endif
        @if ($claim->photo_path)<a href="{{ route('panel.laundry_claims.photo', $claim) }}" class="mt-2 inline-block"><img src="{{ route('panel.laundry_claims.photo', $claim) }}" alt="{{ __('laundry_claims.show.photo') }}" class="max-h-56 rounded-lg border border-gray-200" loading="lazy"></a>@endif
        <dl class="mt-3 grid grid-cols-[1fr_auto] gap-x-4 gap-y-1 border-t border-gray-200 pt-2 text-sm">
            <dt class="text-gray-600">{{ __('laundry_claims.show.work') }}</dt><dd class="text-right tabular-nums">{{ Money::show($work) }}</dd>
            @if ($claim->worth_paisa !== null)<dt class="text-gray-600">{{ __('laundry_claims.show.worth') }}</dt><dd class="text-right tabular-nums">{{ Money::show($claim->worth_paisa) }}</dd>@endif
            @if ($claim->age_months !== null)<dt class="text-gray-600">{{ __('laundry_claims.show.age') }}</dt><dd class="text-right">{{ __('laundry_claims.show.months', ['n' => Display::number($claim->age_months)]) }}</dd>@endif
            @if ($claim->proposed_paisa !== null)<dt class="text-gray-600">{{ __('laundry_claims.show.proposed') }} ({{ __('laundry_claims.show.proposed_how.'.$claim->proposed_how) }})</dt><dd class="text-right tabular-nums">{{ Money::show($claim->proposed_paisa) }}</dd>@endif
            @if (in_array($claim->state, ['agreed', 'settled'], true) || $claim->agreed_paisa > 0)<dt class="font-semibold">{{ __('laundry_claims.show.agreed') }}</dt><dd class="text-right font-semibold tabular-nums">{{ Money::show($claim->agreed_paisa) }}</dd>@endif
            @if ($claim->letoff_how)<dt class="text-gray-600">{{ __('laundry_claims.show.letoff') }} ({{ __('laundry_claims.show.letoff_how.'.$claim->letoff_how) }})</dt><dd class="text-right tabular-nums">{{ Money::show($claim->letoff_paisa) }}</dd>@endif
            @if ($paid > 0)<dt class="text-gray-600">{{ __('laundry_claims.show.paid') }}</dt><dd class="text-right tabular-nums">{{ Money::show($paid) }}</dd>@endif
            @if ($claim->state === 'agreed')<dt class="font-medium text-rose-700">{{ __('laundry_claims.show.left') }}</dt><dd class="text-right font-medium tabular-nums text-rose-700">{{ Money::show($left) }}</dd>@endif
        </dl>
        @if ($claim->state === 'open' && $claim->proposed_paisa === null)<p class="help">{{ __('laundry_claims.show.no_rule') }}</p>@endif
        @if (filled($claim->reason))<p class="mt-2 text-sm"><span class="text-gray-600">{{ __('laundry_claims.show.reason') }}:</span> {{ $claim->reason }}</p>@endif
        <p class="mt-3 text-xs text-gray-600">{{ __('laundry_claims.show.made', ['name' => $claim->creator?->name ?? '-', 'time' => $when($claim->created_at)]) }}@if ($claim->decided_at) · {{ __('laundry_claims.show.decided', ['name' => $claim->decider?->name ?? '-', 'time' => $when($claim->decided_at)]) }}@endif</p>
        <p class="mt-2 flex flex-wrap gap-4 text-sm">
            @if (Route::has('panel.laundry_work.show'))@allowed('service.laundry.order.view')<a href="{{ route('panel.laundry_work.show', $claim->order_id) }}" class="underline">{{ __('laundry_claims.show.work_page') }}</a>@endallowed @endif
            @if ($bill)@allowed('service.laundry.bill.view')<a href="{{ route('panel.laundry_bills.show', $bill) }}" class="underline">{{ __('laundry_claims.show.bill', ['number' => Display::digits($bill->number())]) }}</a>@endallowed @endif
        </p>
    </section>

    @if ($claim->payments->isNotEmpty())
        <section class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ __('laundry_claims.show.payments') }}</h2>
            <ul class="mt-1 divide-y divide-gray-100 text-sm">
                @foreach ($claim->payments as $payment)
                    <li class="py-2"><p class="flex flex-wrap justify-between gap-2"><span>{{ Display::date($payment->voucher->voucher_date) }} · {{ Display::digits((string) $payment->voucher->number) }}@unless ($payment->stands()) <span class="text-red-700">({{ __('laundry_claims.show.undone') }})</span>@endunless</span>
                            <span class="tabular-nums">@if ($payment->money_paisa > 0){{ __('laundry_claims.show.money', ['sum' => Money::show($payment->money_paisa)]) }}@endif @if ($payment->credit_paisa > 0){{ __('laundry_claims.show.credit', ['sum' => Money::show($payment->credit_paisa)]) }}@endif</span></p>
                        @if ($manages && $payment->stands())
                            <details class="mt-1"><summary class="cursor-pointer text-emerald-800">{{ __('laundry_claims.pay.back') }}</summary><p class="help">{{ __('laundry_claims.pay.back_help') }}</p>
                                <form method="POST" action="{{ route('panel.laundry_claims.payments.back', $payment) }}" class="mt-1 flex flex-wrap items-end gap-2">@csrf<div class="min-w-0 flex-1"><label class="label" for="back_{{ $loop->index }}">{{ __('laundry_claims.fields.reason') }}</label><input id="back_{{ $loop->index }}" name="reason" maxlength="250" class="input" required></div><button type="submit" class="btn-danger">{{ __('laundry_claims.pay.back') }}</button></form></details>
                        @endif</li>
                @endforeach
            </ul></section>
    @endif

    @if ($manages && $claim->state === 'agreed' && $left > 0)
        <form method="POST" action="{{ route('panel.laundry_claims.pay', $claim) }}" class="card mb-4 max-w-3xl" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}">
            <h2 class="mb-2 font-semibold">{{ __('laundry_claims.pay.title') }}</h2>
            <div class="grid grid-cols-2 gap-3"><x-form.select name="payments[0][account_id]" :label="__('laundry_claims.pay.from')" :options="$accounts" :value="$cash" /><x-form.number name="payments[0][amount]" :label="__('laundry_claims.pay.sum')" /></div>
            <p class="help">{{ __('laundry_claims.pay.help') }}</p>@error('payments')<p class="error">{{ $message }}</p>@enderror
            @if ($claim->order->party_id)<div class="mt-2 sm:max-w-xs"><x-form.number name="on_account" :label="__('laundry_claims.pay.on_account')" /></div><p class="help">{{ __('laundry_claims.pay.on_account_help', ['sum' => Money::show($owes)]) }}</p>
            @else<p class="help">{{ __('laundry_claims.pay.no_account') }}</p>@endif
            <button type="submit" class="btn-primary mt-3">{{ __('laundry_claims.pay.save') }}</button>
        </form>
    @endif

    @if ($decides)
        <details class="card mb-4 max-w-3xl" @if ($claim->state === 'open' || $errors->hasAny(['agreed', 'let_off'])) open @endif><summary class="cursor-pointer font-semibold">{{ __('laundry_claims.agree.title') }}</summary>
            <form method="POST" action="{{ route('panel.laundry_claims.agree', $claim) }}" class="mt-2 grid gap-3" novalidate>@csrf
                <p class="text-sm text-gray-600">{{ __('laundry_claims.agree.help') }}</p>
                <div class="sm:max-w-xs"><x-form.number name="agreed" :label="__('laundry_claims.fields.agreed')" :value="$claim->state === 'open' ? ($claim->proposed_paisa === null ? null : Money::toTaka($claim->proposed_paisa)) : Money::toTaka($claim->agreed_paisa)" required /></div>
                <x-form.checkbox name="let_off" :label="__('laundry_claims.agree.let_off', ['sum' => Money::show($claim->letoff_paisa ?: $work)])" :checked="$claim->letoff_how !== null" />
                @error('let_off')<p class="error">{{ $message }}</p>@enderror
                <div><button type="submit" class="btn-primary">{{ __('laundry_claims.agree.save') }}</button></div>
            </form></details>
    @endif
    @if ($manages && in_array($claim->state, ['open', 'agreed', 'settled'], true))
        <details class="card mb-4 max-w-3xl"><summary class="cursor-pointer font-semibold">{{ __('laundry_claims.found.title') }}</summary>
            <form method="POST" action="{{ route('panel.laundry_claims.found', $claim) }}" class="mt-2 grid gap-3">@csrf<p class="text-sm text-gray-600">{{ __('laundry_claims.found.help') }}</p>
                @if ($paid > 0)<x-form.checkbox name="back" :label="__('laundry_claims.found.back', ['sum' => Money::show($paid)])" />@endif
                <div><button type="submit" class="btn-secondary">{{ __('laundry_claims.found.save') }}</button></div></form></details>
    @endif
    @if ($manages && $claim->isOpen() && $paid === 0)
        <details class="card mb-4 max-w-3xl" @if ($errors->has('reason')) open @endif><summary class="cursor-pointer font-semibold">{{ __('laundry_claims.refuse.title') }}</summary>
            <form method="POST" action="{{ route('panel.laundry_claims.refuse', $claim) }}" class="mt-2 grid gap-3" novalidate>@csrf<p class="text-sm text-gray-600">{{ __('laundry_claims.refuse.help') }}</p>
                <x-form.text name="reason" :label="__('laundry_claims.refuse.reason')" maxlength="250" required />
                <div><button type="submit" class="btn-secondary">{{ __('laundry_claims.refuse.save') }}</button></div></form></details>
    @endif
    @if ($manages && in_array($claim->state, ['refused', 'found'], true))
        <form method="POST" action="{{ route('panel.laundry_claims.reopen', $claim) }}">@csrf<button type="submit" class="btn-link !px-0">{{ __('laundry_claims.reopen') }}</button></form>
    @endif
</x-layouts.panel>
