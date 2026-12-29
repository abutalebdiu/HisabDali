{{-- M68.03 The money of one booking on its page: all, paid, left, what is due when, take, give back, papers. Only for who sees sums. Needs $booking, $money, $dues, $papers, $rules, $accounts, $cash, $key. Added by hand (batch 40). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; use Carbon\CarbonImmutable;
    $row = 'flex justify-between gap-3'; $may_take = Access::allows('service.events.money.take') && $booking->state !== 'cancelled'; $may_all = Access::allows('service.events.money.manage'); $plain = fn (int $p) => rtrim(rtrim(Money::toTaka($p), '0'), '.'); @endphp
<section class="card"><h2 class="font-semibold">{{ __('event_money.show.title') }}</h2><dl class="mt-2 space-y-1">
    @if ($booking->state !== 'cancelled')<div class="{{ $row }} text-base font-semibold"><dt>{{ __('event_money.show.total') }}</dt><dd>{{ Money::show($money['total']) }}</dd></div>
        @if ($money['vat'] > 0)<div class="{{ $row }} text-sm text-gray-600"><dt>{{ __('event_money.show.vat') }}</dt><dd>{{ Money::show($money['vat']) }}</dd></div>@endif
        <div class="{{ $row }}"><dt>{{ __('event_money.show.paid') }}</dt><dd>{{ Money::show($money['paid']) }}</dd></div>
        @if ($money['over'] === 0)<div class="{{ $row }} text-base font-semibold"><dt>{{ __('event_money.show.due') }}</dt><dd>{{ Money::show($money['due']) }}</dd></div>@endif
    @else<div class="{{ $row }}"><dt>{{ __('event_money.show.paid') }}</dt><dd>{{ Money::show($money['taken']) }}</dd></div>@endif
    @if ($money['kept'] > 0)<div class="{{ $row }}"><dt>{{ __('event_money.show.kept') }}</dt><dd>{{ Money::show($money['kept']) }}</dd></div>@endif
    @if ($money['back'] > 0)<div class="{{ $row }}"><dt>{{ __('event_money.show.back') }}</dt><dd>{{ Money::show($money['back']) }}</dd></div>@endif
    @if ($money['over'] > 0)<div class="{{ $row }} text-base font-semibold"><dt>{{ __('event_money.show.over') }}</dt><dd>{{ Money::show($money['over']) }}</dd></div>@endif
</dl>
@if ($dues)<h3 class="mt-3 text-sm font-medium">{{ __('event_money.show.dues') }}</h3><ul class="text-sm">@foreach ($dues as $due)<li @class([$row, 'py-1', 'text-rose-700' => $due['late']])><span>{{ __('event_money.dues.'.$due['kind']) }}, {{ $due['by'] === null ? __('event_money.no_day') : __('event_money.by_day', ['day' => Display::date(CarbonImmutable::parse($due['by']))]) }}@if ($due['late']) ({{ __('event_money.show.late') }})@endif</span><span class="shrink-0">{{ $due['left'] === 0 ? __('event_money.show.ok') : Money::show($due['left']) }}</span></li>@endforeach</ul>@endif
</section>

@if ($may_take && $money['due'] > 0)
    <form method="POST" action="{{ route('panel.event_money.pay', $booking) }}" class="card" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}">
        <h2 class="font-semibold">{{ __('event_money.show.pay') }}</h2>@if ($booking->state === 'held')<p class="help">{{ __('event_bookings.form.money_help') }}</p>@endif
        <div class="mt-2 grid grid-cols-2 gap-3"><x-form.number name="paid" :label="__('event_money.fields.paid')" /><x-form.select name="account_id" :label="__('event_money.fields.account_id')" :options="$accounts" :value="$cash" /></div>
        <button type="submit" class="btn-primary mt-3">{{ __('event_money.show.pay_save') }}</button></form>
@endif
@if ($may_all && $money['over'] > 0)
    <form method="POST" action="{{ route('panel.event_money.settle', $booking) }}" class="card" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}">
        <h2 class="font-semibold">{{ __('event_money.show.over_title') }}</h2><p class="help">{{ __('event_money.show.over_help') }}</p>
        <div class="mt-2 grid grid-cols-2 gap-3"><x-form.number name="back" id="settle_back" :label="__('event_money.fields.back')" :value="$plain($money['over'])" /><x-form.select name="account_id" id="settle_account" :label="__('event_money.fields.account_id')" :options="$accounts" :value="$cash" /></div>
        <div class="mt-3 flex flex-wrap gap-2"><button type="submit" class="btn-primary">{{ __('event_money.show.back_save') }}</button><button type="submit" name="stay" value="1" class="btn-secondary">{{ __('event_money.show.keep_save') }}</button></div></form>
@endif
@if ($papers->isNotEmpty())<section class="card text-sm"><h2 class="font-semibold">{{ __('event_money.show.papers') }}</h2><ul class="mt-2 divide-y divide-gray-100">
    @foreach ($papers as $paper)<li class="{{ $row }} py-2"><span>{{ Display::date($paper->voucher_date) }} · {{ __('event_money.paper.'.$paper->voucher_type) }} {{ Display::digits((string) $paper->number) }}@if ($paper->status !== 'posted') ({{ __('event_money.show.gone') }})@endif</span><span class="shrink-0">{{ $paper->voucher_type === 'advance_back' ? '- ' : '' }}{{ Money::show((int) $paper->total_paisa) }}</span></li>@endforeach</ul>
    @if ($may_all && $booking->state === 'done')<details class="mt-2" @if ($errors->has('reason')) open @endif><summary class="cursor-pointer text-gray-600">{{ __('event_money.show.unbill') }}</summary><form method="POST" action="{{ route('panel.event_money.unbill', $booking) }}" class="mt-2 flex items-end gap-2" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}"><div class="min-w-0 flex-1"><x-form.text name="reason" :label="__('event_money.fields.reason')" maxlength="200" /></div><button type="submit" class="btn-secondary shrink-0">{{ __('event_money.show.unbill_save') }}</button></form></details>@endif</section>
@elseif ($may_all && $booking->state === 'done')
    <details class="card text-sm" @if ($errors->has('reason')) open @endif><summary class="cursor-pointer text-gray-600">{{ __('event_money.show.unbill') }}</summary><form method="POST" action="{{ route('panel.event_money.unbill', $booking) }}" class="mt-2 flex items-end gap-2" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}"><div class="min-w-0 flex-1"><x-form.text name="reason" :label="__('event_money.fields.reason')" maxlength="200" /></div><button type="submit" class="btn-secondary shrink-0">{{ __('event_money.show.unbill_save') }}</button></form></details>
@endif
<details class="card text-sm"><summary class="cursor-pointer font-semibold">{{ __('event_money.show.rules') }}</summary>@if ($rules === [])<p class="mt-2 text-gray-600">{{ __('event_money.show.rules_none') }}</p>@else<ul class="mt-2 list-disc space-y-1 pl-5">@foreach ($rules as $rule)<li>{{ $rule }}</li>@endforeach</ul>@endif</details>
