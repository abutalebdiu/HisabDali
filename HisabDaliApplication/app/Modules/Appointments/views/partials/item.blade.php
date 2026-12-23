{{-- M42.02 One visit in the list of a day. Needs $visit, $grace, $turn (DayPlan::$turns of it, or null). Added by hand (batch 26). --}}
@php use App\Modules\Appointments\Support\VisitWords; use App\Support\Display; @endphp
<li id="v-{{ $visit->getKey() }}" class="px-3 py-3 sm:px-4">
    <div class="flex items-start justify-between gap-3">
        <a href="{{ route('panel.appointments.show', $visit) }}" class="flex min-w-0 items-start gap-3 hover:underline">
            <span class="w-14 shrink-0 text-center">
                <span class="block text-lg font-semibold">{{ VisitWords::time($visit->state === 'planned' || $visit->serial === null ? $visit->starts_at : ($visit->came_at ?? $visit->starts_at)) }}</span>
                @if ($visit->serial !== null)<span class="block text-xs text-gray-600">{{ __('appointments.serial') }} {{ Display::number($visit->serial) }}</span>@endif
            </span>
            <span class="min-w-0">
                <span class="block font-medium">{{ $visit->name() }}</span>
                <span class="block text-sm text-gray-700">{{ VisitWords::lines($visit) }}</span>
                @if ($visit->state === 'waiting')
                    <span class="block text-sm text-amber-900">@if ($turn){{ __('appointments.wait.turn', ['wait' => VisitWords::wait($turn['from']), 'time' => VisitWords::time($turn['from'])]) }}@if ($turn['over']) · {{ __('appointments.wait.over') }}@endif @else{{ __('appointments.wait.unknown') }}@endif</span>
                @elseif ($visit->state === 'active')
                    <span class="block text-sm text-violet-800">{{ __('appointments.began', ['time' => VisitWords::time($visit->began_at), 'end' => VisitWords::time($visit->ends_at)]) }}</span>
                @endif
                @if ($visit->note)<span class="block text-xs text-gray-600">{{ $visit->note }}</span>@endif
            </span>
        </a>
        @include('appointments::partials.state')
    </div>
    <div class="mt-2">@include('appointments::partials.steps', ['to' => 'day'])</div>
</li>
