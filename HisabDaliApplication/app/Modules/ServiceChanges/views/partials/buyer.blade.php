{{--
    M81.08 On the buyer's page of a booking: another time that was asked for (by the provider: yes or no; by the buyer: take it
    back), what was changed, and the form to change it. Draws nothing where there is nothing to say. Needs $booking. Added by hand (batch 23).
--}}
@php
    use App\Modules\ServiceBookings\Models\ServiceBooking as B; use App\Modules\ServiceBookings\Support\BookingWords as W; use App\Modules\ServiceCatalog\Support\Slots;
    use App\Modules\ServiceChanges\Models\ServiceMove; use App\Modules\ServiceChanges\Support\Moves; use App\Modules\ServiceProviders\Support\Availability; use App\Support\Display;
    $moveBox = 'mt-5 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm';
    $moveOpen = $booking->state === B::CONFIRMED ? Moves::open($booking) : null;
    $moveDone = ServiceMove::query()->where('service_booking_id', $booking->getKey())->where('state', ServiceMove::AGREED)->orderBy('answered_at')->get();
    $moveAhead = in_array($booking->state, [B::REQUESTED, B::CONFIRMED], true) && $booking->starts_at->isFuture() && (int) $booking->term('moves_max') > 0;
    $moveNot = $moveAhead && $moveOpen === null ? Moves::whyNot($booking) : null;
    $moveFree = $moveAhead && $moveOpen === null && $moveNot === null && $booking->provider !== null ? Availability::freeDays($booking->provider) : [];
    $moveNow = $booking->day->toDateString();
@endphp
@if ($booking->state === B::CANCELLED && ! $booking->bills()->where('kind', 'cancel')->exists())
    <p class="mt-3 px-1 text-sm text-gray-600">{{ __('service_changes.cancel.was_free') }}</p>
@endif
@if ($moveOpen)
    @php $words = ['new' => W::when($moveOpen->to_day, $moveOpen->to_slot), 'old' => W::when($moveOpen->from_day, $moveOpen->from_slot), 'provider' => $booking->provider_name, 'until' => W::time($moveOpen->answer_by)]; @endphp
    <section id="time" class="mt-5 rounded-2xl border border-amber-300 bg-amber-50 p-5 shadow-sm">
        @if ($moveOpen->side === ServiceMove::PROVIDER)
            <h2 class="font-semibold text-gray-900">{{ __('service_changes.buyer.offer', $words) }}</h2>
            <p class="mt-2 text-lg font-bold text-gray-900">{{ $words['new'] }}</p>
            <p class="mt-1 text-sm text-gray-700">@if ($moveOpen->reason){{ __('service_booking.show.reason', ['reason' => __('service_booking.reasons.'.$moveOpen->reason)]) }} @endif{{ __('service_changes.buyer.offer_note', $words) }}</p>
            <div class="mt-4 flex flex-wrap gap-3">
                <form method="POST" action="{{ route('services.booking.time.answer', [$booking->number, $moveOpen->getKey(), 'agree']) }}">@csrf<button type="submit" class="inline-flex h-12 items-center justify-center rounded-xl bg-teal-600 px-6 font-semibold text-white hover:bg-teal-700">{{ __('service_changes.buyer.yes') }}</button></form>
                <form method="POST" action="{{ route('services.booking.time.answer', [$booking->number, $moveOpen->getKey(), 'refuse']) }}">@csrf<button type="submit" class="inline-flex h-12 items-center justify-center rounded-xl border border-gray-400 bg-white px-6 font-semibold text-gray-800 hover:bg-gray-50">{{ __('service_changes.buyer.no') }}</button></form>
            </div>
        @else
            <h2 class="font-semibold text-gray-900">{{ __('service_changes.buyer.waits', $words) }}</h2>
            <p class="mt-1 text-sm text-gray-700">{{ __('service_changes.buyer.waits_note', $words) }}</p>
            <form method="POST" action="{{ route('services.booking.time.answer', [$booking->number, $moveOpen->getKey(), 'take_back']) }}" class="mt-4">@csrf<button type="submit" class="inline-flex h-12 items-center justify-center rounded-xl border border-gray-400 bg-white px-6 font-semibold text-gray-800 hover:bg-gray-50">{{ __('service_changes.buyer.take_back') }}</button></form>
        @endif
    </section>
@endif
@if ($moveDone->isNotEmpty())
    <section class="{{ $moveBox }}">
        <h2 class="font-semibold text-gray-900">{{ __('service_changes.changed') }}</h2>
        <ul class="mt-2 space-y-1 text-sm text-gray-700">@foreach ($moveDone as $move)<li>{{ __('service_changes.from_to', ['old' => W::when($move->from_day, $move->from_slot), 'new' => W::when($move->to_day, $move->to_slot)]) }}</li>@endforeach</ul>
    </section>
@endif
@if ($moveAhead && $moveOpen === null)
    <details class="{{ $moveBox }}" id="move" @if ($errors->has('time')) open @endif>
        <summary class="cursor-pointer font-medium text-teal-700">{{ __('service_changes.buyer.title') }}</summary>
        @if ($moveNot !== null)
            <p class="mt-2 text-sm text-gray-700">{{ __('service_changes.errors.'.$moveNot[0], $moveNot[1]) }}</p>
        @elseif ($moveFree === [])
            <p class="mt-2 text-sm text-gray-700">{{ __('service_changes.buyer.none', ['provider' => $booking->provider_name]) }}</p>
        @else
            <p class="mt-2 text-sm text-gray-600">{{ __('service_changes.buyer.'.($booking->state === B::REQUESTED ? 'note_open' : 'note_confirmed'), ['provider' => $booking->provider_name]) }} {{ __('service_changes.buyer.left', ['count' => Display::number((int) $booking->term('moves_max') - $booking->moves), 'hours' => Display::number((int) $booking->term('moves_hours'))]) }}</p>
            <form method="POST" action="{{ route('services.booking.time.ask', $booking->number) }}" class="mt-3 max-w-sm space-y-3" novalidate>
                @csrf
                <div>
                    <label for="time_pick" class="label">{{ __('service_changes.fields.time') }}</label>
                    <select id="time_pick" name="time" class="input h-12" required>
                        <option value="">{{ __('ui.select_one') }}</option>
                        @foreach ($moveFree as $day => $slots)
                            <optgroup label="{{ W::day($day) }}">
                                @foreach ($slots as $slot)
                                    @continue ($day === $moveNow && $slot === $booking->slot)
                                    <option value="{{ $day.'|'.$slot }}" @selected(old('time') === $day.'|'.$slot)>{{ W::when($day, $slot) }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                    @error('time')<p class="error">{{ $message }}</p>@enderror
                </div>
                <button type="submit" class="inline-flex h-12 w-full items-center justify-center rounded-xl bg-teal-600 px-6 font-semibold text-white hover:bg-teal-700 sm:w-auto">{{ __('service_changes.buyer.'.($booking->state === B::REQUESTED ? 'button_open' : 'button_confirmed')) }}</button>
            </form>
        @endif
    </details>
@endif
