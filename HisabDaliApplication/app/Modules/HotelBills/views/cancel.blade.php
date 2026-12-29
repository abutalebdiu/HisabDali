{{-- M69.04 A booking is called off, or the guest did not come: what the rules say, what is kept and what goes back. Needs $stay, $state, $came, $money, $rules, $row, $kept (null = no rule), $daysLeft, $accounts, $cash, $key. Added by hand (batch 41). --}}
@php use App\Modules\HotelBills\Support\StayRules; use App\Modules\Ledger\Support\Money; use App\Support\Display; $plain = fn (int $p) => StayRules::plain(Money::toTaka($p)); $paid = $money['paid']; $no_show = $state === 'no_show'; $title = __('hotel_bills.cancel.'.($no_show ? 'title_no_show' : 'title')); @endphp
<x-layouts.panel :title="$title">
    <a href="{{ route('panel.hotel_stays.show', $stay) }}" class="btn-link !px-0">← {{ $stay->code() }}</a>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $title }}</h1><p class="mb-3 text-gray-700">{{ $stay->guest() }} · {{ __('hotel_bills.room_n', ['n' => $stay->roomsLabel()]) }} · {{ $stay->daysLabel() }}</p>
    @if ($came)<div class="mb-3 flex flex-wrap gap-2 text-sm">@foreach (['no_show', 'cancelled'] as $s)<a href="{{ route('panel.hotel_bills.cancel', ['hotelStay' => $stay, 'state' => $s]) }}" @if ($state === $s) aria-current="page" @endif @class(['rounded-lg px-3 py-1.5', 'bg-emerald-700 text-white' => $state === $s, 'bg-gray-100 text-gray-700' => $state !== $s])>{{ __('hotel_bills.cancel.is_'.$s) }}</a>@endforeach</div>@endif
    <form method="POST" action="{{ route('panel.hotel_bills.cancel.save', $stay) }}" class="card max-w-2xl space-y-3" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}"><input type="hidden" name="state" value="{{ $state }}">
        <p>{{ $daysLeft >= 0 ? __('hotel_bills.cancel.left_days', ['n' => Display::number($daysLeft)]) : __('hotel_bills.cancel.gone_days') }} {{ __('hotel_bills.cancel.paid', ['sum' => Money::show($paid)]) }}</p>
        @if ($paid > 0)
            <p class="text-sm">{{ $kept === null ? __('hotel_bills.cancel.no_rule') : __($no_show ? 'hotel_bills.cancel.rule_no_show' : 'hotel_bills.cancel.rule', ['days' => Display::number($row['days'] ?? 0), 'n' => Display::number(StayRules::plain($no_show ? $rules['no_show'] : $row['percent'])), 'keep' => Money::show($kept), 'back' => Money::show($paid - $kept)]) }}</p>
            <x-form.number name="keep" :label="__('hotel_bills.fields.keep')" :value="$kept === null ? null : $plain($kept)" />
            @if ($kept !== null)<x-form.text name="why" :label="__('hotel_bills.fields.why')" maxlength="200" />@endif
            <div class="grid grid-cols-2 gap-3"><x-form.number name="back" :label="__('hotel_bills.fields.back')" :value="$kept === null ? null : $plain($paid - $kept)" /><x-form.select name="account_id" :label="__('hotel_bills.fields.account_id')" :options="$accounts" :value="$cash" /></div>
            <p class="help">{{ __('hotel_bills.cancel.back_help') }}</p>
        @endif
        <x-form.text name="reason" :label="__('hotel_bills.fields.reason')" maxlength="200" :required="! $no_show" />
        @error('state')<p class="error">{{ $message }}</p>@enderror
        <p class="help">{{ __('hotel_bills.cancel.free') }}</p>
        <button type="submit" class="btn-danger">{{ __('hotel_bills.cancel.'.($no_show ? 'save_no_show' : 'save')) }}</button></form>
</x-layouts.panel>
