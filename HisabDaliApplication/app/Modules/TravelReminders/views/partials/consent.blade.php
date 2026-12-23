{{-- M44.06 On the page of a booking: what the customer said about SMS, or the question. Needs $booking. Only while the agency sends SMS. Added by hand (batch 28). --}}
@php
    use App\Modules\TravelReminders\Support\Consents;
    $asks = $booking->isOpen() && \App\Support\Access\Access::allowsAny(\App\Modules\TravelReminders\Controllers\TravelReminderController::WORKS) && Consents::worthAsking(\App\Support\Access\CurrentBusiness::get());
    $said = $asks ? Consents::of(\App\Support\Access\CurrentBusiness::get(), (string) $booking->party_id) : null;
@endphp
@if ($asks)
    <form method="POST" action="{{ route('panel.travel_reminders.consent', $booking->party_id) }}" class="card mb-4 flex flex-wrap items-center gap-2 !py-3 text-sm">@csrf
        <span class="text-gray-700">{{ __('travel_reminders.consent.'.($said === null ? 'question' : ($said ? 'said_yes' : 'said_no'))) }}</span>
        @if ($said !== true)<button type="submit" name="yes" value="1" class="btn-secondary">{{ __('travel_reminders.consent.yes') }}</button>@endif
        @if ($said !== false)<button type="submit" name="yes" value="0" class="btn-link text-gray-600">{{ __('travel_reminders.consent.no') }}</button>@endif
    </form>
@endif
