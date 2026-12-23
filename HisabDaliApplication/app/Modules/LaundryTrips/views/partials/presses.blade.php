{{-- M43.04 What can be done with a trip now. Needs $trip, $to (show, sheet, day), $sees. Added by hand (batch 27). --}}
@php
    use App\Support\Access\Access;
    $steps = match ($trip->state) { 'asked' => ['start'], 'on_way' => $trip->isFetch() ? ['fetched', 'not_home'] : ['not_home'], 'not_home' => [], default => [] };
    $steps = array_filter($steps, fn ($s) => $s !== 'start' || $trip->isFetch() || $trip->order?->state === 'ready');
@endphp
<div class="mt-2 flex flex-wrap items-center gap-2 print:hidden">
    @if ($sees && $trip->mobile && $trip->isOpen())<a href="tel:{{ $trip->mobile }}" class="btn-secondary">{{ __('laundry_work.call') }}<span class="sr-only">: {{ $trip->name() }}</span></a>@endif
    @if (Access::allows('service.laundry.trip.manage'))
        @foreach ($steps as $step)
            <form method="POST" action="{{ route('panel.laundry_trips.step', [$trip, $step]) }}">@csrf<input type="hidden" name="to" value="{{ $to }}"><button type="submit" class="{{ $step === 'not_home' ? 'btn-secondary' : 'btn-primary' }}">{{ __('laundry_trips.press.'.$step) }}<span class="sr-only">: {{ $trip->name() }}</span></button></form>
        @endforeach
        @if ($to !== 'show' && ! $trip->isFetch() && $trip->state === 'on_way')<a href="{{ route('panel.laundry_trips.show', $trip) }}" class="btn-primary">{{ __('laundry_trips.press.brought') }}<span class="sr-only">: {{ $trip->name() }}</span></a>@endif
        @if ($trip->state === 'not_home')
            <form method="POST" action="{{ route('panel.laundry_trips.step', [$trip, 'again']) }}" class="flex flex-wrap items-end gap-2">@csrf<input type="hidden" name="to" value="{{ $to === 'show' ? 'show' : 'day' }}"><label class="sr-only" for="again_{{ $trip->getKey() }}">{{ __('laundry_trips.fields.day') }}</label><input type="date" id="again_{{ $trip->getKey() }}" name="day" value="{{ now('Asia/Dhaka')->addDay()->toDateString() }}" class="input !w-auto"><button type="submit" class="btn-primary">{{ __('laundry_trips.press.again') }}</button></form>
        @endif
        @if ($trip->isFetch() && $trip->state === 'done' && $trip->order_id === null && Access::allows('service.laundry.order.create') && Route::has('panel.laundry_orders.create'))<a href="{{ route('panel.laundry_orders.create', array_filter(['trip' => $trip->getKey(), 'party' => $trip->party_id])) }}" class="btn-primary">{{ __('laundry_trips.write_order') }}<span class="sr-only">: {{ $trip->name() }}</span></a>@endif
    @endif
</div>
