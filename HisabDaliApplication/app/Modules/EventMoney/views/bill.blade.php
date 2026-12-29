{{-- M68.03 The event is over: look at guests and lines once more, then the bill. Needs $booking, $money, $accounts, $cash, $key, $early. Added by hand (batch 40). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; $row = 'flex justify-between gap-3'; @endphp
<x-layouts.panel :title="__('event_money.bill.title')">
    <a href="{{ route('panel.event_bookings.show', $booking) }}" class="btn-link !px-0">← {{ $booking->title }}</a>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('event_money.bill.title') }}: {{ $booking->title }}</h1>
    @if ($early)<p class="card max-w-2xl">{{ __('event_money.errors.too_early', ['day' => Display::date($booking->event_on)]) }}</p>
    @else
    <section class="card mb-4 max-w-2xl"><p>{{ __('event_money.bill.help') }} @if (Access::allows('service.events.booking.manage'))<a href="{{ route('panel.event_bookings.edit', $booking) }}" class="btn-link">{{ __('event_money.bill.change') }}</a>@endif</p>
        <p class="mt-2 {{ $row }}"><span>{{ __('event_bookings.show.guests') }}</span><span class="font-semibold">{{ Display::number($booking->guests) }}@if ($booking->charged_guests !== null) · {{ __('event_bookings.show.charged', ['n' => Display::number($booking->charged_guests)]) }}@endif</span></p>
        <ul class="mt-2 divide-y divide-gray-100">@foreach ($booking->lines as $line)<li class="{{ $row }} py-2"><span>{{ $line->name }}@if ($line->unit === 'per_guest' || $line->qty > 1) · {{ Display::number($line->qty) }} × {{ Money::show($line->rate_paisa) }}@endif</span><span class="shrink-0">{{ Money::show($line->paisa) }}</span></li>@endforeach
            @if ($booking->discount_paisa > 0)<li class="{{ $row }} py-2"><span>{{ __('event_bookings.show.discount') }}</span><span>- {{ Money::show($booking->discount_paisa) }}</span></li>@endif</ul>
        <p class="{{ $row }} border-t border-gray-200 pt-2 font-semibold"><span>{{ __('event_money.show.total') }}</span><span>{{ Money::show($money['total']) }}</span></p>@if ($money['vat'] > 0)<p class="{{ $row }} text-sm text-gray-600"><span>{{ __('event_money.show.vat') }}</span><span>{{ Money::show($money['vat']) }}</span></p>@endif
        <p class="{{ $row }}"><span>{{ __('event_money.show.paid') }}</span><span>{{ Money::show($money['paid']) }}</span></p><p class="{{ $row }} text-lg font-semibold"><span>{{ __('event_money.show.due') }}</span><span>{{ Money::show($money['due']) }}</span></p></section>
    <form method="POST" action="{{ route('panel.event_money.bill.save', $booking) }}" class="card max-w-2xl space-y-3" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}">
        @if ($money['total'] <= 0)<p>{{ __('event_money.bill.free') }}</p>@endif
        <div class="max-w-xs"><x-form.date name="billed_on" :label="__('event_money.fields.billed_on')" :value="$booking->event_on->toDateString()" /></div>
        @if ($money['due'] > 0 && Access::allows('service.events.money.take'))<div class="grid grid-cols-2 gap-3"><x-form.number name="paid" :label="__('event_bookings.fields.paid')" /><x-form.select name="account_id" :label="__('event_money.fields.account_id')" :options="$accounts" :value="$cash" /></div>@endif
        @error('override_reason')<x-form.text name="override_reason" :label="__('event_money.fields.override_reason')" maxlength="200" />@enderror
        <button type="submit" class="btn-primary w-full !py-3 sm:w-auto">{{ __('event_money.bill.save') }}</button></form>
    @endif
</x-layouts.panel>
