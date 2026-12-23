{{--
    M81.08 On the provider's page of a booking: the buyer asks for another time (yes or no), the provider's own question that
    waits, what was changed, and the form to ask. Draws nothing where there is nothing to say. Needs $booking, $ask, $mine. Added by hand (batch 23).
--}}
@php
    use App\Modules\ServiceBookings\Models\BookingAsk; use App\Modules\ServiceBookings\Models\ServiceBooking as B; use App\Modules\ServiceBookings\Support\BookingRules; use App\Modules\ServiceBookings\Support\BookingWords as W; use App\Modules\ServiceCatalog\Support\Slots;
    use App\Modules\ServiceChanges\Models\ServiceMove; use App\Modules\ServiceChanges\Support\Moves; use App\Modules\ServiceProviders\Support\Availability;
    $moveHere = in_array($ask->result, BookingAsk::OPEN, true);
    $moveOpen = $moveHere && $booking->state === B::CONFIRMED ? Moves::open($booking) : null;
    $moveDone = $moveHere ? ServiceMove::query()->where('service_booking_id', $booking->getKey())->where('business_id', $ask->business_id)->where('state', ServiceMove::AGREED)->orderBy('answered_at')->get() : collect();
@endphp
@if ($moveOpen)
    @php $words = ['new' => W::when($moveOpen->to_day, $moveOpen->to_slot), 'old' => W::when($moveOpen->from_day, $moveOpen->from_slot), 'until' => W::time($moveOpen->answer_by)]; @endphp
    <section id="time" class="card border-amber-300 bg-amber-50">
        <h2 class="font-semibold">{{ __('service_changes.panel.'.($moveOpen->side === ServiceMove::BUYER ? 'asked' : 'offered')) }}</h2>
        <p class="mt-2 text-lg font-bold">{{ $words['new'] }}</p>
        <p class="mt-1 text-sm text-gray-700">{{ __('service_changes.panel.'.($moveOpen->side === ServiceMove::BUYER ? 'asked_note' : 'offered_note'), $words) }}</p>
        @allowed('commerce.service.booking.answer')
            <div class="mt-4 flex flex-wrap gap-3">
                @if ($moveOpen->side === ServiceMove::BUYER)
                    <form method="POST" action="{{ route('panel.service_changes.answer', [$booking->number, $moveOpen->getKey(), 'agree']) }}">@csrf<button type="submit" class="btn-primary h-12">{{ __('service_changes.panel.yes') }}</button></form>
                    <form method="POST" action="{{ route('panel.service_changes.answer', [$booking->number, $moveOpen->getKey(), 'refuse']) }}">@csrf<button type="submit" class="btn-secondary h-12">{{ __('service_changes.panel.no') }}</button></form>
                @else
                    <form method="POST" action="{{ route('panel.service_changes.answer', [$booking->number, $moveOpen->getKey(), 'take_back']) }}">@csrf<button type="submit" class="btn-secondary h-12">{{ __('service_changes.panel.take_back') }}</button></form>
                @endif
            </div>
        @endallowed
    </section>
@endif
@if ($moveDone->isNotEmpty())
    <section class="card">
        <h2 class="text-sm font-semibold">{{ __('service_changes.changed') }}</h2>
        <ul class="mt-2 space-y-1 text-sm text-gray-700">@foreach ($moveDone as $move)<li>{{ __('service_changes.panel.by_'.$move->side) }}: {{ __('service_changes.from_to', ['old' => W::when($move->from_day, $move->from_slot), 'new' => W::when($move->to_day, $move->to_slot)]) }}</li>@endforeach</ul>
    </section>
@endif
@if ($mine && $booking->state === B::CONFIRMED && $moveOpen === null)
    @allowed('commerce.service.booking.answer')
        <details class="card" @if ($errors->hasAny(['day', 'slot', 'why'])) open @endif>
            <summary class="cursor-pointer text-sm font-medium">{{ __('service_changes.panel.title') }}</summary>
            <form method="POST" action="{{ route('panel.service_changes.offer', $booking->number) }}" class="mt-3 max-w-sm space-y-3" novalidate>
                @csrf
                <p class="text-sm text-gray-600">{{ __('service_changes.panel.note') }}</p>
                <div><label for="offer_day" class="label">{{ __('service_changes.fields.day') }}</label><input type="date" id="offer_day" name="day" value="{{ old('day', $booking->day->toDateString()) }}" min="{{ Availability::firstDay() }}" max="{{ Availability::lastDay() }}" class="input h-12">@error('day')<p class="error">{{ $message }}</p>@enderror</div>
                <x-form.select name="slot" id="offer_slot" class="h-12" :label="__('service_changes.fields.slot')" required :options="collect(Slots::all())->mapWithKeys(fn ($s) => [$s => Slots::label($s)])" />
                <x-form.select name="why" id="offer_why" class="h-12" :label="__('service_changes.fields.why')" required :options="collect(BookingRules::CALL_OFF)->mapWithKeys(fn ($r) => [$r => __('service_booking.reasons.'.$r)])" :help="__('service_booking.panel.reason_note')" />
                <button type="submit" class="btn-primary h-12">{{ __('service_changes.panel.button') }}</button>
            </form>
        </details>
    @endallowed
@endif
