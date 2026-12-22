{{-- M37.02 How a licence stands, in words. Needs $ends (day or null), $written (something is written at all). Added by hand (batch 21). --}}
@php
    use App\Support\Display;
    $soonDays = (int) \App\Modules\Documents\Support\DocumentSettings::get('soon_days');
    $daysLeft = $ends === null ? null : (int) \Carbon\CarbonImmutable::parse(now('Asia/Dhaka')->toDateString())->diffInDays(\Carbon\CarbonImmutable::parse($ends->toDateString()));
@endphp
@if ($daysLeft === null)
    <span class="text-amber-800">{{ $written ? __('drivers.licence.no_date') : __('drivers.licence.none') }}</span>
@elseif ($daysLeft < 0)
    <span class="font-medium text-rose-700">{{ __('drivers.licence.over', ['day' => Display::date($ends)]) }}</span>
@else
    <span @class(['text-amber-800' => $daysLeft <= $soonDays])>{{ __('drivers.licence.until', ['day' => Display::date($ends)]) }}@if ($daysLeft <= $soonDays) · {{ __('drivers.licence.soon', ['days' => Display::number($daysLeft)]) }}@endif</span>
@endif
