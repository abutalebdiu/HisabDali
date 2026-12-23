{{-- M44.06 On the page of a group: when and where it comes together, and what is still missing. Needs $group. Added by hand (batch 28). --}}
@php use App\Modules\TravelReminders\Support\Gather; use App\Support\Access\Access; $where = Gather::text($group); @endphp
@if ($where !== null)<p class="mt-3 text-sm"><span class="font-medium">{{ __('travel_reminders.gather') }}:</span> {{ $where }}</p>
@elseif ($group->state === 'active')<p class="mt-3 text-sm text-gray-600">{{ __('travel_reminders.gather_unknown') }}</p>@endif
@if ($group->state === 'active' && Access::allows('service.travel.booking.view') && Access::allows('service.travel.traveller.view'))<p class="mt-2 text-sm"><a href="{{ route('panel.travel_reminders.group', $group) }}" class="underline">{{ __('travel_reminders.missing.open') }}</a></p>@endif
