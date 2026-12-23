{{-- M43.04 On the page of an order (laundry_orders): its trips, and a new one to bring it. Needs $order. Added by hand (batch 27). --}}
@php
    use App\Modules\LaundryTrips\Models\LaundryTrip; use App\Modules\LaundryTrips\Support\Trips; use App\Support\Access\Access; use App\Support\Access\CurrentBusiness; use App\Support\Display;
    $trips = Access::allows('service.laundry.trip.view') ? Trips::query(CurrentBusiness::get())->where('order_id', $order->getKey())->orderBy('no')->get() : collect();
    $ask = Access::allowsAll(['service.laundry.trip.view', 'service.laundry.trip.manage']) && $order->isOpen() && $trips->doesntContain(fn ($t) => ! $t->isFetch() && $t->isOpen());
@endphp
@if ($ask || $trips->isNotEmpty())
    <section class="card text-sm"><h2 class="text-base font-semibold">{{ __('laundry_trips.title') }}</h2>
        @if ($trips->isNotEmpty())<ul class="mt-1 divide-y divide-gray-100">@foreach ($trips as $trip)<li class="flex items-start justify-between gap-3 py-2"><a href="{{ route('panel.laundry_trips.show', $trip) }}" class="hover:underline">{{ __('laundry_trips.kinds.'.$trip->kind) }} · {{ Display::date($trip->day) }}@if ($trip->worker_name) · {{ $trip->worker_name }}@endif</a>@include('laundry_trips::partials.state')</li>@endforeach</ul>@endif
        @if ($ask)<p class="mt-2"><a href="{{ route('panel.laundry_trips.create', ['order' => $order->getKey()]) }}" class="btn-secondary">{{ __('laundry_work.bring') }}</a></p>@endif
    </section>
@endif
