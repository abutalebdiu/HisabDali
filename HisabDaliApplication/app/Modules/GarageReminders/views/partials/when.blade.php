{{-- M84.05 When a next service is due, in words: as it was written, the guess, and what is left to drive. Needs $row, $last (km, day or null), $today. Added by hand (batch 47). --}}
@php use App\Support\Display; @endphp
<p>{{ $row->dueText() }}</p>
@if ($row->isOpen() && $row->due_km !== null)
    <p class="text-gray-600">@if ($last === null){{ __('garage_reminders.no_reading') }}@else{{ __('garage_reminders.last_km', ['km' => Display::quantity($last['km']), 'day' => Display::date(\Carbon\CarbonImmutable::parse($last['day']))]) }} · {{ $last['km'] >= $row->due_km ? __('garage_reminders.reached') : __('garage_reminders.left_km', ['km' => Display::quantity($row->due_km - $last['km'])]) }}@endif</p>
    @if (($last['km'] ?? 0) < $row->due_km)<p class="text-gray-600">{{ $row->likely_on === null ? __('garage_reminders.no_day') : __('garage_reminders.guess', ['day' => Display::date($row->likely_on)]) }}</p>@endif
@endif
@if ($row->state === 'done' && $row->done_on)<p class="text-gray-600">{{ __('garage_reminders.closed_on', ['day' => Display::date($row->done_on)]) }}</p>@endif
