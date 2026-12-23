{{-- M43.04 Money taken at the door: who still has it, and the counter taking it over (/panel/laundry_trips/money). Needs what LaundryTripMoneyController::index gives. Added by hand (batch 27). --}}
@php
    use App\Modules\LaundryTrips\Support\TripMoney; use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $open = (string) request()->query('open');
@endphp
<x-layouts.panel :title="__('laundry_trips.nav.money')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('laundry_trips.nav.money') }}</h1>
    <p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('laundry_trips.money.help') }}</p>
    @include('laundry_trips::partials.nav', ['at' => 'money'])
    @if ($people === [])<p class="card text-gray-600">{{ __('laundry_trips.money.none') }}</p>@endif
    @foreach ($people as $person)
        <section class="mb-4">
            <h2 class="mb-1 font-semibold">{{ $person['name'] ?? __('laundry_trips.nobody') }}@if ($person['hand'] > 0): {{ __('laundry_trips.money.hand', ['sum' => Money::show($person['hand'])]) }}@endif</h2>
            <ul class="card divide-y divide-gray-100 !p-0">
                @foreach ($person['trips'] as $trip)
                    @php
                        $mine = $open === (string) $trip->getKey(); $f = $figures[(string) $trip->order_id] ?? ['due' => 0, 'billed' => true]; $hand = max(0, $trip->inHand()); $sum = Display::number(preg_replace('/\.00$/', '', Money::toTaka($hand)));
                        $more = $trip->open_money ? ($trip->received_paisa === 0 || $hand > 0) || ! $f['billed'] : ! $f['billed'];
                    @endphp
                    <li id="t-{{ $trip->getKey() }}" class="px-3 py-3 sm:px-4">
                        <a href="{{ route('panel.laundry_trips.show', $trip) }}" class="hover:underline"><span class="font-medium">{{ $trip->name() }}</span> <span class="text-sm text-gray-600">{{ __('laundry_work.order', ['n' => $trip->order->number()]) }} · {{ $trip->number() }} · {{ Display::date($trip->day) }}</span></a>
                        <span class="block text-sm text-gray-700">{{ __('laundry_trips.money.line', ['taken' => Money::show($trip->taken_paisa), 'due' => Money::show($f['due'])]) }}@if (! $f['billed']) · {{ __('laundry_trips.money.no_bill') }}@endif</span>
                        @if (($gap = TripMoney::gap($trip)) !== '')<span class="block text-sm text-amber-900">{{ $gap }}</span>@endif
                        @if ($may && $more)
                            <form method="POST" action="{{ route('panel.laundry_trips.receive', $trip) }}" class="mt-2 flex flex-wrap items-end gap-2" novalidate>
                                @csrf<input type="hidden" name="form_key" value="{{ $mine ? old('form_key', Str::uuid()) : Str::uuid() }}">
                                <div><label for="a_{{ $trip->no }}" class="label">{{ __('laundry_trips.fields.amount') }}</label><input type="text" inputmode="decimal" id="a_{{ $trip->no }}" name="amount" value="{{ $mine ? old('amount', $sum) : $sum }}" class="input !w-32" autocomplete="off"></div>
                                <div><label for="c_{{ $trip->no }}" class="label">{{ __('laundry_trips.fields.account_id') }}</label><select id="c_{{ $trip->no }}" name="account_id" class="input">@foreach ($accounts as $id => $label)<option value="{{ $id }}" @selected((string) ($mine ? old('account_id', $cash) : $cash) === (string) $id)>{{ $label }}</option>@endforeach</select></div>
                                @if ($mine && ($errors->hasAny(['new_name', 'new_mobile', 'party_id']) || old('new_mobile')))
                                    <div><label for="n_{{ $trip->no }}" class="label">{{ __('laundry_trips.fields.name') }}</label><input type="text" id="n_{{ $trip->no }}" name="new_name" value="{{ old('new_name', $trip->customer_name) }}" class="input" maxlength="100"></div>
                                    <div><label for="m_{{ $trip->no }}" class="label">{{ __('laundry_trips.fields.mobile') }}</label><input type="tel" id="m_{{ $trip->no }}" name="new_mobile" value="{{ old('new_mobile', $trip->mobile) }}" class="input" maxlength="20"></div>
                                @endif
                                @if ($mine && ($errors->has('override_reason') || old('override_reason')))<div><label for="o_{{ $trip->no }}" class="label">{{ __('parties.credit.override_reason') }}</label><input type="text" id="o_{{ $trip->no }}" name="override_reason" value="{{ old('override_reason') }}" class="input" maxlength="200"></div>@endif
                                <button type="submit" class="btn-primary">{{ __('laundry_trips.money.button') }}<span class="sr-only">: {{ $trip->name() }}</span></button>
                            </form>
                        @endif
                        @if ($mine)@foreach (collect($errors->all())->unique() as $words)<p class="error">{{ $words }}</p>@endforeach @endif
                        @if ($settles && $trip->open_money && ($trip->received_paisa > 0 || $f['due'] === 0))
                            <details class="mt-2" @if ($mine && $errors->has('settle_note')) open @endif><summary class="btn-link cursor-pointer !px-0 text-sm">{{ __('laundry_trips.money.settle') }}</summary>
                                <form method="POST" action="{{ route('panel.laundry_trips.settle', $trip) }}" class="mt-1 flex flex-wrap items-end gap-2">@csrf<div class="grow"><label for="w_{{ $trip->no }}" class="label">{{ __('laundry_trips.fields.settle_note') }}</label><input type="text" id="w_{{ $trip->no }}" name="settle_note" class="input" maxlength="200" value="{{ $mine ? old('settle_note') : '' }}"></div><button type="submit" class="btn-secondary">{{ __('laundry_trips.money.settle_button') }}</button></form>
                                <p class="help">{{ __('laundry_trips.money.settle_help') }}</p>
                            </details>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endforeach
</x-layouts.panel>
