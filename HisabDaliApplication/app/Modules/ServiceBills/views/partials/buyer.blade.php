{{-- M81.09, M81.08 The bill on the buyer's page of a booking: as soon as it is made, with everything the provider wrote as taken. Needs $booking. Draws nothing without a bill. Added by hand (batch 23). --}}
@php
    use App\Modules\ServiceBills\Models\ServiceBill; use App\Modules\ServiceBookings\Support\BookingWords as W; use App\Support\Display;
    $bill = in_array($booking->state, ['done', 'cancelled'], true) ? ServiceBill::query()->where('service_booking_id', $booking->getKey())->with(['lines', 'payments'])->orderByDesc('issued_at')->first()?->setRelation('booking', $booking) : null;
@endphp
@if ($bill)
    <section class="mt-5 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm" id="bill">
        <div class="flex flex-wrap items-center gap-3"><h2 class="font-semibold text-gray-900">{{ __('service_bill.title.'.$bill->kind) }}</h2> @include('service_bills::partials.state')</div>
        <p class="mt-1 text-xs text-gray-500">{{ Display::digits($bill->number) }} · {{ W::time($bill->issued_at) }}</p>
        @if ($bill->total_paisa === 0)
            <p class="mt-3 text-sm text-gray-700">{{ __('service_bill.nothing') }}</p>
        @else
            <div class="mt-3">@include('service_bills::partials.lines', ['lines' => $bill->lines, 'total' => $bill->total_paisa])</div>
            @include('service_bills::partials.sums')
            @if ($bill->isOpen())
                <p class="mt-3 rounded-lg bg-teal-50 px-3 py-2 text-sm text-teal-900">{{ __('service_bill.buyer.'.($bill->kind === ServiceBill::CANCEL ? 'pay_cancel' : 'pay'), ['provider' => $bill->provider_name]) }}</p>
            @endif
            @includeIf('service_bills::partials.pay_online')
            @include('service_bills::partials.payments')
            @if ($bill->payments->isNotEmpty())<p class="mt-2 text-xs text-gray-600">{{ __('service_bill.buyer.wrong') }}</p>@endif
            <p class="mt-4"><a href="{{ route('services.booking.bill', $booking->number) }}" class="inline-flex h-10 items-center rounded-xl border border-teal-600 px-4 text-sm font-semibold text-teal-700 hover:bg-teal-50">{{ __('service_bill.paper') }}</a></p>
        @endif
    </section>
@endif
