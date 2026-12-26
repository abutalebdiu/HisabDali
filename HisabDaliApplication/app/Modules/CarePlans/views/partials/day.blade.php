{{-- M57.03 A day in words: today, tomorrow, else the date. Needs $day (Y-m-d or date), $today. Added by hand (batch 35). --}}
@php $d = \Carbon\CarbonImmutable::parse($day); $gap = (int) \Carbon\CarbonImmutable::parse($today)->diffInDays($d, false); @endphp
{{ $gap === 0 ? __('care_plans.today') : ($gap === 1 ? __('care_plans.tomorrow') : \App\Support\Display::date($d)) }}
