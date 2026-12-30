{{--
    M81.05 One booking for the provider. Needs $booking, $ask (how this business
    was asked), $open (it waits here, or $mine), $mine (this business has the
    job, or did it not long ago: address and mobile may show). Added by hand (batch 22).
--}}
@php
    use App\Modules\ServiceBookings\Models\BookingAsk as A; use App\Modules\ServiceBookings\Support\BookingRules; use App\Modules\ServiceBookings\Support\BookingWords as W; use App\Support\Display;
    $result = W::result($ask, $booking); $past = $result === 'past'; $until = $ask->result === A::DONE ? $booking->contactUntil() : null;
    $words = fn (array $keys) => collect($keys)->mapWithKeys(fn ($r) => [$r => __('service_booking.reasons.'.$r)]);
    $phone = str_starts_with((string) $booking->buyer_mobile, '+88') ? substr($booking->buyer_mobile, 3) : (string) $booking->buyer_mobile;
@endphp
<x-layouts.panel :title="$booking->number">
    <a href="{{ route('panel.service_bookings.index') }}" class="btn-link !px-0">← {{ __('service_booking.panel.back') }}</a>
    <h1 class="mt-2 mb-4 flex flex-wrap items-center gap-3 text-xl font-semibold sm:text-2xl"><span class="font-mono">{{ $booking->number }}</span> <span class="rounded-full bg-gray-100 px-3 py-1 text-xs font-semibold text-gray-700">{{ __('service_booking.panel.results.'.$result) }}</span></h1>
    @foreach (array_unique($errors->all()) as $message)<p class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $message }}</p>@endforeach
    <div class="grid gap-4 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            <section class="card">
                <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[9rem_1fr]">
                    <dt class="text-gray-500">{{ __('service_booking.show.service') }}</dt><dd class="font-medium">{{ W::what($booking) }} × {{ Display::number($booking->quantity) }}</dd>
                    <dt class="text-gray-500">{{ __('service_booking.show.when') }}</dt><dd class="font-medium">{{ W::when($ask->day, $ask->slot) }}</dd>
                    <dt class="text-gray-500">{{ __('service_booking.show.price') }}</dt><dd>{{ $booking->parent_id !== null || $booking->service_contract_id !== null ? __($booking->parent_id !== null ? 'service_warranty.free' : 'service_contracts.job.price') : W::price($booking->price_type, $booking->quantity, $ask->unit_paisa, $ask->visit_paisa, $ask->estimate_paisa) }}</dd>
                    <dt class="text-gray-500">{{ __('service_booking.show.where') }}</dt><dd class="break-words">@if ($mine && $booking->address !== ''){{ Display::digits($booking->address) }}, @endif{{ W::place($booking->district, $booking->upazila) }}</dd>
                    @include('service_offices::partials.booking_place')
                    @if ($open)
                        <dt class="text-gray-500">{{ __('service_booking.panel.buyer') }}</dt><dd>@if ($mine){{ $booking->buyer_name }}@if ($phone !== ''), <a href="tel:{{ $phone }}" class="btn-link !px-0">{{ Display::digits($phone) }}</a>@endif @else{{ W::firstName($booking->buyer_name) }}@endif</dd>
                        <dt class="text-gray-500">{{ __('service_booking.show.payment') }}</dt><dd>{{ __('service_booking.show.payment_after', ['way' => __('service_booking.payments.'.$booking->payment)]) }}</dd>
                        <dt class="text-gray-500">{{ __('service_booking.fields.problem') }}</dt><dd class="whitespace-pre-line break-words">{{ blank($booking->problem) ? __('service_booking.panel.no_text') : ($mine ? $booking->problem : W::covered($booking->problem)) }}</dd>
                    @endif
                    @if ($ask->reason)<dt class="text-gray-500">{{ __('service_booking.fields.reason') }}</dt><dd>{{ $result === 'absent' ? __('service_job.absent.'.$ask->reason) : __('service_booking.reasons.'.$ask->reason) }}</dd>@endif
                </dl>
                @if ($open && $booking->photos->isNotEmpty())
                    <h2 class="mt-4 text-sm font-medium">{{ __('service_booking.fields.photos') }}</h2>
                    <p class="mt-2 flex flex-wrap gap-2">@foreach ($booking->photos as $photo)<a href="{{ route('panel.service_bookings.photo', [$booking->number, $photo->getKey()]) }}"><img src="{{ route('panel.service_bookings.photo', [$booking->number, $photo->getKey()]) }}" alt="{{ __('service_booking.show.photo', ['n' => Display::number($loop->iteration)]) }}" loading="lazy" class="h-28 w-28 rounded-lg object-cover"></a>@endforeach</p>
                @endif
                @if (! $mine)<p class="mt-4 text-sm text-gray-600">{{ __('service_booking.panel.'.($open ? 'before' : ($ask->result === A::DONE ? 'closed' : 'gone'))) }}</p>@elseif ($until !== null)<p class="mt-4 text-sm text-gray-600">{{ __('service_booking.panel.contact_until', ['time' => W::time($until)]) }}</p>@endif
                @if ($past)<p class="mt-4 text-sm text-gray-600">{{ __('service_booking.panel.past') }}</p>@endif
            </section>

            {{-- Batch 23, each draws nothing when it has nothing to say: the job (M81.06, M81.07), the bill (M81.09), another time (M81.08), the job card and the books (M81.11), complaints (M81.15). Each needs $booking, $ask, $mine. --}}
            {{-- M81.13 (batch 24): the warranty, and the list of goods before the work. --}}
            @includeWhen($mine, 'service_members::partials.booking', ['side' => 'provider'])
            @includeWhen((string) $booking->business_id === App\Support\Access\CurrentBusiness::id(), 'service_plans::partials.booking_note', ['panel' => true])
            @includeIf('service_warranty::partials.panel')
            @includeIf('service_warranty::partials.goods_panel')
            @includeIf('service_jobs::partials.panel')
            @includeIf('service_bills::partials.panel')
            @includeIf('service_changes::partials.panel')
            @includeIf('service_books::partials.panel')
            @includeIf('service_board::partials.panel')
            {{-- Batch 24 (M81.12): stars, and how often this buyer was not at home. --}}
            @include('service_ratings::partials.panel')
            @allowed('commerce.service.booking.answer')
                @if ($ask->result === A::WAITING)
                    <form method="POST" action="{{ route('panel.service_bookings.confirm', $booking->number) }}" class="card">
                        @csrf
                        <input type="hidden" name="at" value="{{ $booking->day->toDateString().'|'.$booking->slot }}">
                        <p class="mb-3 text-sm font-medium text-amber-800">{{ __('service_booking.panel.until', ['time' => W::time($ask->answer_by)]) }}</p>
                        <p class="mb-3 text-sm text-gray-600">{{ __('service_booking.panel.confirm_note') }}</p>
                        <button type="submit" class="btn-primary">{{ __('service_booking.panel.confirm') }}</button>
                    </form>
                @endif
                @if ($ask->result === A::WAITING || in_array($booking->state, ['confirmed', 'on_the_way'], true) && $ask->result === A::CONFIRMED)
                    @php [$key, $route, $list] = $ask->result === A::WAITING ? ['decline', 'decline', BookingRules::DECLINE] : ['call_off', 'call_off', BookingRules::CALL_OFF_ALL]; @endphp
                    <details class="card" @if ($errors->has('reason')) open @endif>
                        <summary class="cursor-pointer text-sm font-medium">{{ __('service_booking.panel.'.$key) }}</summary>
                        <form method="POST" action="{{ route('panel.service_bookings.'.$route, $booking->number) }}" class="mt-3 max-w-sm space-y-3" novalidate>
                            @csrf
                            @if ($key === 'call_off')<p class="text-sm text-gray-600">{{ __('service_booking.panel.call_off_note') }}</p>@include('service_ratings::partials.call_off')@endif
                            <x-form.select name="reason" :label="__('service_booking.fields.reason')" required :options="$words($list)" :help="__('service_booking.panel.reason_note')" />
                            <button type="submit" class="btn-danger">{{ __('service_booking.panel.'.$key) }}</button>
                        </form>
                    </details>
                @endif
            @endallowed
        </div>
    </div>
</x-layouts.panel>
