{{-- M63.03 On the page of a ticket: what the customer said about SMS, or the question. Needs $ticket. Only while the shop sends SMS. Added by hand (batch 38). --}}
@php
    use App\Modules\RepairSms\Support\Consents;
    $asks = $ticket->party_id !== null && \App\Support\Access\Access::allowsAny(\App\Modules\RepairSms\Controllers\RepairSmsController::WORKS) && Consents::worthAsking(\App\Support\Access\CurrentBusiness::get());
    $said = $asks ? Consents::of(\App\Support\Access\CurrentBusiness::get(), (string) $ticket->party_id) : null;
@endphp
@if ($asks)
    <form method="POST" action="{{ route('panel.repair_sms.consent', $ticket->party_id) }}" class="mt-3 flex flex-wrap items-center gap-2 text-sm">@csrf
        <span class="text-gray-700">{{ __('repair_sms.consent.'.($said === null ? 'question' : ($said ? 'said_yes' : 'said_no'))) }}</span>
        @if ($said !== true)<button type="submit" name="yes" value="1" class="btn-secondary">{{ __('repair_sms.consent.yes') }}</button>@endif
        @if ($said !== false)<button type="submit" name="yes" value="0" class="btn-link text-gray-600">{{ __('repair_sms.consent.no') }}</button>@endif
    </form>
@endif
