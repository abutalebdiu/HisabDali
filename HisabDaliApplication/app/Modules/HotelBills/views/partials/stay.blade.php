{{-- M69.04 The money of one stay on the page of its booking: all, paid, left; take money, write on the room, bill the rooms so far, give back; its papers (the page itself has the links to check-out and calling off). Draws nothing for who may not see sums. Needs $stay (HotelStay). Added by hand (batch 41). --}}
@php use App\Modules\HotelBills\Support\StayPage; use App\Modules\HotelBills\Support\StayRules; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $sees = Access::allows('service.hotel.bill.view'); $may_write = Access::allows('service.hotel.bill.record'); $may_all = $sees && Access::allows('service.hotel.bill.manage'); $in = $stay->state === 'in'; $row = 'flex justify-between gap-3';
    $b = $sees ? StayPage::of($stay) : null; $money = $b['money'] ?? null; $words = StayRules::words($stay->rules); @endphp
@if ($sees)
<section class="card"><h2 class="font-semibold">{{ __('hotel_bills.show.title') }}</h2><dl class="mt-2 space-y-1">
    @if (! $stay->isOff())<div class="{{ $row }}"><dt>{{ __('hotel_bills.show.rooms') }}</dt><dd>{{ Money::show($money['rooms']) }}</dd></div>
        @if ($money['to_bill'] > 0 && $money['to_bill'] !== $money['rooms'])<div class="{{ $row }} text-sm text-gray-600"><dt>{{ __('hotel_bills.show.to_bill') }}</dt><dd>{{ Money::show($money['to_bill']) }}</dd></div>@endif
        @if ($money['charges'] > 0)<div class="{{ $row }}"><dt>{{ __('hotel_bills.show.charges') }}</dt><dd>{{ Money::show($money['charges']) }}</dd></div>@endif
        <div class="{{ $row }} text-base font-semibold"><dt>{{ __('hotel_bills.show.total') }}</dt><dd>{{ Money::show($money['total']) }}</dd></div>
        @if ($money['vat'] > 0)<div class="{{ $row }} text-sm text-gray-600"><dt>{{ __('hotel_bills.show.vat') }}</dt><dd>{{ Money::show($money['vat']) }}</dd></div>@endif
        <div class="{{ $row }}"><dt>{{ __('hotel_bills.show.paid') }}</dt><dd>{{ Money::show($money['paid']) }}</dd></div>@if ($money['agent'] > 0)<div class="{{ $row }} text-sm text-gray-600"><dt>{{ __('hotel_bills.show.agent') }}</dt><dd>{{ Money::show($money['agent']) }}</dd></div>@endif
        @if ($money['over'] === 0)<div class="{{ $row }} text-base font-semibold"><dt>{{ __('hotel_bills.show.due') }}</dt><dd>{{ Money::show($money['due']) }}</dd></div>@endif @endif
    @if ($money['kept'] > 0)<div class="{{ $row }}"><dt>{{ __('hotel_bills.show.kept') }}</dt><dd>{{ Money::show($money['kept']) }}</dd></div>@endif
    @if ($money['back'] > 0)<div class="{{ $row }}"><dt>{{ __('hotel_bills.show.back') }}</dt><dd>{{ Money::show($money['back']) }}</dd></div>@endif
    @if ($money['over'] > 0)<div class="{{ $row }} text-base font-semibold"><dt>{{ __('hotel_bills.show.over') }}</dt><dd>{{ Money::show($money['over']) }}</dd></div>@endif
</dl>@if ($b['advance'] > 0)<p class="mt-2 text-sm text-amber-800">{{ __('hotel_bills.show.advance', ['sum' => Money::show($b['advance'])]) }}</p>@endif
<div class="mt-3 flex flex-wrap gap-2">@if ($in && $may_write)<a href="{{ route('panel.hotel_bills.room', ['room' => (string) \App\Modules\HotelStays\Support\Stays::roomsNow($stay)->first()?->getKey(), 'from' => 'stay']) }}" class="btn-secondary">{{ __('hotel_bills.show.charge') }}</a>@endif
    <a href="{{ route('panel.hotel_bills.paper', $stay) }}" class="btn-secondary">{{ __('hotel_bills.show.paper') }}</a></div></section>
@if ($may_write && ! $stay->isOff() && $money['due'] > 0)
    <form method="POST" action="{{ route('panel.hotel_bills.pay', $stay) }}" class="card" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $b['key'] }}"><h2 class="font-semibold">{{ __('hotel_bills.show.pay') }}</h2>
        <div class="mt-2 grid grid-cols-2 gap-3"><x-form.number name="paid" :label="__('hotel_bills.fields.paid')" /><x-form.select name="account_id" :label="__('hotel_bills.fields.account_id')" :options="$b['accounts']" :value="$b['cash']" /></div>
        <button type="submit" class="btn-primary mt-3">{{ __('hotel_bills.show.pay_save') }}</button></form>
@endif
@if ($may_write && $b['open_nights'] > 0)
    <form method="POST" action="{{ route('panel.hotel_bills.nights', $stay) }}" class="card text-sm" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $b['key'] }}"><p>{{ __('hotel_bills.show.nights_help', ['n' => Display::number($b['open_nights'])]) }}</p>
        @error('override_reason')<x-form.text name="override_reason" :label="__('hotel_bills.fields.override_reason')" maxlength="200" />@enderror<button type="submit" class="btn-secondary mt-2">{{ __('hotel_bills.show.nights') }}</button></form>
@endif
@if ($may_all && $money['over'] > 0)
    <form method="POST" action="{{ route('panel.hotel_bills.settle', $stay) }}" class="card" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $b['key'] }}"><h2 class="font-semibold">{{ __('hotel_bills.show.over_title') }}</h2><p class="help">{{ __('hotel_bills.show.over_help') }}</p>
        <div class="mt-2 grid grid-cols-2 gap-3"><x-form.number name="back" id="settle_back" :label="__('hotel_bills.fields.back')" :value="StayRules::plain(Money::toTaka($money['over']))" /><x-form.select name="account_id" id="settle_account" :label="__('hotel_bills.fields.account_id')" :options="$b['accounts']" :value="$b['cash']" /></div>
        <div class="mt-3 flex flex-wrap gap-2"><button type="submit" class="btn-primary">{{ __('hotel_bills.show.back_save') }}</button><button type="submit" name="stay" value="1" class="btn-secondary">{{ __('hotel_bills.show.keep_save') }}</button></div></form>
@endif
@if ($b['papers']->isNotEmpty())<section class="card text-sm"><h2 class="font-semibold">{{ __('hotel_bills.show.papers') }}</h2><ul class="mt-2 divide-y divide-gray-100">
    @foreach ($b['papers'] as $paper)<li class="py-2"><div class="{{ $row }}"><span>{{ Display::date($paper->voucher_date) }} · {{ __('hotel_bills.kinds.'.($paper->voucher_type === 'sale' ? $paper->metaValue('hotel_kind') : $paper->voucher_type)) }} {{ Display::digits((string) $paper->number) }}@if ($paper->status !== 'posted') ({{ __('hotel_bills.show.gone') }})@endif</span><span class="shrink-0">{{ in_array($paper->voucher_type, ['advance_back', 'sale_return'], true) ? '- ' : '' }}{{ Money::show((int) $paper->total_paisa) }}</span></div>
        @if ($may_all && $in && $b['charges']->contains($paper))<details class="mt-1"><summary class="cursor-pointer text-gray-600">{{ __('hotel_bills.show.uncharge') }}</summary><form method="POST" action="{{ route('panel.hotel_bills.uncharge', [$stay, $paper]) }}" class="mt-2 flex items-end gap-2" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $b['key'] }}"><div class="min-w-0 flex-1"><label class="label" for="why_{{ $paper->getKey() }}">{{ __('hotel_bills.fields.reason') }}</label><input class="input" id="why_{{ $paper->getKey() }}" name="reason" maxlength="200"></div><button type="submit" class="btn-secondary shrink-0">{{ __('hotel_bills.show.uncharge_save') }}</button></form></details>@endif</li>@endforeach</ul>
    @error('reason')<p class="error">{{ $message }}</p>@enderror</section>@endif
@if ($may_all && $stay->state === 'out')<details class="card text-sm"><summary class="cursor-pointer text-gray-600">{{ __('hotel_bills.show.undo') }}</summary><form method="POST" action="{{ route('panel.hotel_bills.back_in', $stay) }}" class="mt-2 flex items-end gap-2" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $b['key'] }}"><div class="min-w-0 flex-1"><label class="label" for="undo_reason">{{ __('hotel_bills.fields.reason') }}</label><input class="input" id="undo_reason" name="reason" maxlength="200"></div><button type="submit" class="btn-secondary shrink-0">{{ __('hotel_bills.show.undo_save') }}</button></form></details>@endif
<details class="card text-sm"><summary class="cursor-pointer font-semibold">{{ __('hotel_bills.show.rules') }}</summary>@if ($words === [])<p class="mt-2 text-gray-600">{{ __('hotel_bills.show.rules_none') }}</p>@else<ul class="mt-2 list-disc space-y-1 pl-5">@foreach ($words as $rule)<li>{{ $rule }}</li>@endforeach</ul>@endif</details>
@elseif ($in && $may_write)
<p><a href="{{ route('panel.hotel_bills.room', ['room' => (string) \App\Modules\HotelStays\Support\Stays::roomsNow($stay)->first()?->getKey(), 'from' => 'stay']) }}" class="btn-secondary">{{ __('hotel_bills.show.charge') }}</a></p>
@endif
