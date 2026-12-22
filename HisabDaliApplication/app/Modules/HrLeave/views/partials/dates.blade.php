{{-- M79.03 From, to and how many days of a leave. Needs $leave. Added by hand (batch 19). --}}
@php use App\Modules\HrLeave\Support\LeaveBook; use App\Support\Display; @endphp
<span class="whitespace-nowrap">{{ Display::date($leave->from_day) }}@if (! $leave->to_day->equalTo($leave->from_day)) – {{ Display::date($leave->to_day) }}@endif</span>
<span class="block text-xs text-gray-500">{{ __('hr_leave.days', ['count' => LeaveBook::show($leave->halves)]) }}@if ($leave->half_part) · {{ __('hr_leave.parts.'.$leave->half_part) }}@endif</span>
