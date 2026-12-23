{{-- M81.08 Cancelling on the buyer's page: what it costs now stands above the button and goes with it, so nobody pays what they have not read. Draws nothing once the work has begun. Needs $booking. Added by hand (batch 23). --}}
@php
    use App\Modules\ServiceBookings\Support\BookingRules; use App\Modules\ServiceChanges\Support\Cancels; use App\Modules\Ledger\Support\Money;
    $cancelMay = Cancels::may($booking); $cancelCost = $cancelMay ? Cancels::charge($booking) : 0;
@endphp
@if ($cancelMay)
    <details class="mt-5 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm" id="cancel" @if ($errors->has('booking') && $cancelCost > 0) open @endif>
        <summary class="cursor-pointer font-medium text-red-700">{{ __('service_booking.show.cancel') }}</summary>
        <p @class(['mt-2 text-sm', 'rounded-lg bg-amber-50 px-3 py-2 font-medium text-amber-900' => $cancelCost > 0, 'text-gray-700' => $cancelCost === 0])>{{ Cancels::words($booking) }}</p>
        @include('service_ratings::partials.cancel')
        <p class="mt-2 text-sm text-gray-600">{{ __('service_changes.cancel.final') }}</p>
        <form method="POST" action="{{ route('services.booking.cancel', $booking->number) }}" class="mt-3 max-w-sm space-y-3">
            @csrf
            <input type="hidden" name="charge" value="{{ $cancelCost }}">
            <x-form.select name="reason" id="cancel_reason" :label="__('service_booking.fields.reason')" :options="collect(BookingRules::CANCEL)->mapWithKeys(fn ($r) => [$r => __('service_booking.reasons.'.$r)])" :help="__('service_booking.show.optional')" />
            <button type="submit" class="btn-danger h-12">{{ $cancelCost > 0 ? __('service_changes.cancel.sure_costs', ['amount' => Money::show($cancelCost)]) : __('service_booking.show.cancel_sure') }}</button>
        </form>
    </details>
@endif
