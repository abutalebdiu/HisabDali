{{-- M42.02 How many come when, and who booked and did not come (/panel/appointments/report?by=hour|weekday|staff|service). Needs what DayPageController::report gives. Added by hand (batch 26). --}}
@php use App\Modules\Appointments\Support\VisitReport; @endphp
<x-layouts.panel :title="__('appointments.nav.report')">
    @include('appointments::partials.nav', ['at' => 'report'])
    @php ob_start(); @endphp
        <div><label for="r_by" class="label">{{ __('appointments.by_word') }}</label><select id="r_by" name="by" class="input">@foreach (VisitReport::BY as $key)<option value="{{ $key }}" @selected($by === $key)>{{ __('appointments.by.'.$key) }}</option>@endforeach</select></div>
    @php $boxes = ob_get_clean(); @endphp
    @include('reports::partials.frame', ['filters' => $boxes, 'keep' => []])
    <p class="mb-3 text-sm text-gray-600">{{ __('appointments.report_help') }}</p>
    @include('reports::partials.table', ['money' => true])
</x-layouts.panel>
