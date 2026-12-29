{{-- M69.04 Check-out: the day he left, what it comes to, what is paid now, owed or paid by the agent. Needs $stay, $at (StayMoney::reckon, null = cannot), $why (words of a refusal), $rest, $accounts, $cash, $key, $agent, $agentPays (he took the money of the guest). Added by hand (batch 41). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; use Carbon\CarbonImmutable; $row = 'flex justify-between gap-3'; $manage = Access::allows('service.hotel.bill.manage'); @endphp
<x-layouts.panel :title="__('hotel_bills.checkout.title')">
    <a href="{{ route('panel.hotel_stays.show', $stay) }}" class="btn-link !px-0">← {{ $stay->code() }}</a>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('hotel_bills.checkout.title') }}: {{ __('hotel_bills.room_n', ['n' => $stay->roomsLabel()]) }}</h1>
    <p class="mb-3 text-gray-700">{{ $stay->guest() }} · {{ $stay->daysLabel() }}</p>
    @if ($why)<p class="card mb-3 max-w-2xl text-red-700" role="alert">{{ $why }}</p>@endif
    @if ($at)
        <form method="GET" action="{{ route('panel.hotel_bills.checkout', $stay) }}" class="card mb-4 max-w-2xl">
            <div class="flex flex-wrap items-end gap-3"><div class="min-w-0 flex-1"><label for="left_day" class="label">{{ __('hotel_bills.checkout.day') }}</label><input type="date" id="left_day" name="day" class="input" value="{{ $at['day'] }}" min="{{ $stay->arrive_on->toDateString() }}" max="{{ $stay::today() }}"></div><button type="submit" class="btn-secondary">{{ __('hotel_bills.checkout.again') }}</button></div>
            @if ($at['unslept'] > 0)<label class="mt-3 flex items-start gap-2 text-sm"><input type="checkbox" name="rest" value="1" class="mt-1" @checked($rest)><span>{{ __('hotel_bills.checkout.rest', ['n' => Display::number($at['unslept']), 'sum' => Money::show($at['unslept_paisa'])]) }}</span></label>
                <p class="mt-2 text-sm text-amber-800">{{ __('hotel_bills.checkout.'.($rest ? 'earlier_all' : 'earlier'), ['n' => Display::number($at['unslept'])]) }}</p>@endif
            @if ($at['extra'] > 0)<p class="mt-2 text-sm text-amber-800">{{ __('hotel_bills.checkout.later', ['n' => Display::number($at['extra'])]) }}</p>@endif
            @if ($at['unpriced'])<p class="mt-2 text-sm text-red-700">{{ __('hotel_bills.checkout.unpriced') }} @if (Access::allows('service.hotel.booking.manage'))<a href="{{ route('panel.hotel_stays.edit', $stay) }}" class="btn-link">{{ $stay->code() }}</a>@endif</p>@endif
        </form>
        <section class="card mb-4 max-w-2xl"><ul class="divide-y divide-gray-100">
            @if ($at['billed_rooms'] > 0)<li class="{{ $row }} py-2"><span>{{ __('hotel_bills.checkout.billed') }}</span><span class="shrink-0">{{ Money::show($at['billed_rooms']) }}</span></li>@endif
            @foreach ($at['lines'] as $line)<li class="{{ $row }} py-2"><span>{{ __('hotel_bills.checkout.line', ['room' => Display::digits($line['room']), 'n' => Display::number($line['qty'])]) }} <span class="text-sm text-gray-600">× {{ Money::show($line['rate']) }}</span></span><span class="shrink-0">{{ Money::show($line['paisa']) }}</span></li>@endforeach
            @if ($at['lines'] === [] && $at['billed_rooms'] === 0)<li class="py-2 text-gray-600">{{ __('hotel_bills.checkout.no_nights') }}</li>@endif
            @if ($at['charges'] > 0)<li class="{{ $row }} py-2"><a href="{{ route('panel.hotel_bills.paper', $stay) }}" class="btn-link !px-0">{{ __('hotel_bills.show.charges') }}</a><span class="shrink-0">{{ Money::show($at['charges']) }}</span></li>@endif</ul>
            <p class="{{ $row }} border-t border-gray-200 pt-2 font-semibold"><span>{{ __('hotel_bills.show.total') }}</span><span>{{ Money::show($at['total']) }}</span></p>
            @if ($at['vat'] > 0)<p class="{{ $row }} text-sm text-gray-600"><span>{{ __('hotel_bills.show.vat') }}</span><span>{{ Money::show($at['vat']) }}</span></p>@endif
            <p class="{{ $row }}"><span>{{ __('hotel_bills.show.paid') }}</span><span>{{ Money::show($at['paid']) }}</span></p>
            <p class="{{ $row }} text-lg font-semibold"><span>{{ __('hotel_bills.show.'.($at['over'] > 0 ? 'over' : 'due')) }}</span><span>{{ Money::show($at['over'] > 0 ? $at['over'] : $at['due']) }}</span></p></section>
        <form method="POST" action="{{ route('panel.hotel_bills.checkout.save', $stay) }}" class="card max-w-2xl space-y-3" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}"><input type="hidden" name="day" value="{{ $at['day'] }}"><input type="hidden" name="rest" value="{{ $rest ? 1 : 0 }}"><input type="hidden" name="seen" value="{{ $at['total'] }}">
            <h2 class="font-semibold">{{ __('hotel_bills.checkout.now') }}</h2>
            @if ($at['lines'] !== [])<details @if ($errors->has('discount_value') || filled(old('discount_value'))) open @endif><summary class="cursor-pointer text-gray-700">{{ __('hotel_bills.checkout.discount') }}</summary><div class="mt-2 grid grid-cols-2 gap-3"><x-form.number name="discount_value" :label="__('hotel_bills.fields.discount_value')" /><x-form.select name="discount_type" :label="__('hotel_bills.fields.discount_type')" :options="__('hotel_bills.discount_types')" value="amount" /></div></details>@endif
            @if ($at['due'] > 0)<div class="grid grid-cols-2 gap-3"><x-form.number name="paid" :label="__('hotel_bills.fields.paid')" /><x-form.select name="account_id" :label="__('hotel_bills.fields.account_id')" :options="$accounts" :value="$cash" /></div><p class="help">{{ __('hotel_bills.checkout.left_help') }}</p>
                @if ($agent)<x-form.number name="agent" :label="__('hotel_bills.fields.agent')" :value="$agentPays ? \App\Modules\HotelBills\Support\StayRules::plain(Money::toTaka($at['due'])) : null" :help="__('hotel_bills.checkout.agent_help')" />@endif
            @elseif ($at['over'] > 0 && $manage)<div class="grid grid-cols-2 gap-3"><x-form.number name="back" :label="__('hotel_bills.fields.back')" /><x-form.select name="account_id" :label="__('hotel_bills.fields.account_id')" :options="$accounts" :value="$cash" /></div><p class="help">{{ __('hotel_bills.checkout.back_help') }}</p>@endif
            @error('override_reason')<x-form.text name="override_reason" :label="__('hotel_bills.fields.override_reason')" maxlength="200" />@enderror
            @foreach (['form', 'day'] as $f)@error($f)<p class="error">{{ $message }}</p>@enderror @endforeach
            <button type="submit" class="btn-primary w-full !py-3 sm:w-auto">{{ __('hotel_bills.checkout.save') }}</button></form>
    @endif
</x-layouts.panel>
