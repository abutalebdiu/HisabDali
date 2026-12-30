{{-- M26.08 What a press on "approve and send" does: people, owners, guardians, SMS and their cost, what cannot go now; and the test to oneself. Needs $incident, $plan, $smsLeft, $canSms. Added by hand (batch 49). --}}
@php
    use App\Modules\Breaches\Support\BreachMessenger;
    use App\Support\Display;
    use App\Modules\Ledger\Support\Money;
    $n = fn ($key, $value) => __('breaches.plan.'.$key, ['n' => Display::number((string) $value)]);
    $channels = (array) $incident->notice_channels;
@endphp
<div class="mt-4 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm">
    <h3 class="font-semibold text-gray-900">{{ __('breaches.plan.title') }}</h3>
    @if ($plan['people'] + $plan['owners'] === 0)
        <p class="mt-1">{{ __('breaches.plan.nobody') }}</p>
    @else
        <ul class="mt-1 list-disc space-y-1 pl-5">
            @if ($plan['people'] > 0)<li>{{ $n('people', $plan['people']) }}</li>@endif
            @if ($plan['owners'] > 0)<li>{{ $n('owners', $plan['owners']) }}</li>@endif
            @if ($plan['guardians'] > 0 && $plan['sms'] > 0)<li>{{ $n('guardians', $plan['guardians']) }}</li>@endif
            @if ($plan['sms'] > 0)
                <li>{{ __('breaches.plan.sms', ['n' => Display::number((string) $plan['sms']), 'parts' => Display::number((string) $plan['segments']), 'cost' => Money::show($plan['cost'])]) }}</li>
                @if ($plan['sms'] > $smsLeft)<li>{{ __('breaches.plan.sms_days', ['left' => Display::number((string) $smsLeft)]) }}</li>@endif
            @elseif (! in_array('sms', $channels, true))
                <li>{{ __('breaches.plan.sms_none') }}</li>
            @endif
        </ul>
    @endif
    @if (in_array('sms', $channels, true) && ! $canSms)<p class="mt-2 font-medium text-amber-900">{{ __('breaches.plan.sms_off') }}</p>@endif
    @if (in_array('push', $channels, true) && ! BreachMessenger::pushWorks())<p class="mt-2 text-amber-900">{{ __('breaches.plan.push_off') }}</p>@endif
    @if (BreachMessenger::supportPhone() === '')<p class="mt-2 text-amber-900">{{ __('breaches.plan.no_phone') }}</p>@endif
</div>
@if (! $incident->notice_approved_at)
<form method="POST" action="{{ route('admin.breach_incidents.notice.test', $incident) }}" class="mt-3">
    @csrf
    <button type="submit" class="btn-secondary">{{ __('breaches.test_button') }}</button>
    <p class="help">{{ __('breaches.test_help') }}</p>
</form>
@endif
