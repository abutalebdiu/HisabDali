{{-- M84.05 On a job card: what the customer said about SMS (or the question), and what became of the SMS that the vehicle is ready. Needs $job (with party). Only while the garage sends SMS. Added by hand (batch 47). --}}
@php
    use App\Modules\GarageReminders\Controllers\GarageReminderController; use App\Modules\GarageReminders\Support\Consents; use App\Modules\GarageReminders\Support\GarageSms; use App\Modules\GarageReminders\Support\SmsRules; use App\Support\Access\Access; use App\Support\Access\CurrentBusiness;
    $garage = CurrentBusiness::get(); $asks = Access::allowsAny(GarageReminderController::WORKS) && Consents::worthAsking($garage); $said = $asks ? Consents::of($garage, (string) $job->party_id) : null;
    $item = $asks && $job->state === 'ready' && SmsRules::on($garage, 'ready') ? GarageSms::ready($garage, (string) $job->getKey())->first() : null;
@endphp
@if ($asks)
    <section class="card mt-4 text-sm print:hidden">
        @if ($item !== null && ($item->told !== null || $item->noSms === null) && ($item->told !== null || $job->ready_at?->gt(now()->subDays((int) SmsRules::get('ready_late_days')))))<p class="mb-1 font-medium">{{ __('garage_sms.ready.'.($item->told?->state ?? (SmsRules::isOpenHour() ? 'waits' : 'later'))) }}</p>@endif
        <form method="POST" action="{{ route('panel.garage_sms.consent', $job->party_id) }}" class="flex flex-wrap items-center gap-2">@csrf
            <span class="text-gray-700">{{ __('garage_sms.consent.'.($said === null ? 'question' : ($said ? 'said_yes' : 'said_no'))) }}</span>
            @if ($said !== true)<button type="submit" name="yes" value="1" class="btn-secondary">{{ __('garage_sms.consent.yes') }}</button>@endif
            @if ($said !== false)<button type="submit" name="yes" value="0" class="btn-link text-gray-600">{{ __('garage_sms.consent.no') }}</button>@endif
        </form>
    </section>
@endif
