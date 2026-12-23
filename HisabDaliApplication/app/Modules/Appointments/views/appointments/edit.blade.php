{{-- M42.02 A visit changed: another time, other services or staff. Needs $visit, $planned and what AppointmentController::form gives. Added by hand (batch 26). --}}
<x-layouts.panel :title="__('appointments.form.change_title')">
    <a href="{{ route('panel.appointments.show', $visit) }}" class="btn-link !px-0">← {{ $visit->name() }}</a>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('appointments.form.change_title') }}</h1>
    <div class="max-w-3xl">@include('appointments::appointments._form', ['action' => route('panel.appointments.update', $visit), 'method' => 'PUT', 'look' => route('panel.appointments.edit', $visit), 'party' => null, 'time' => null, 'weeks' => null])</div>
</x-layouts.panel>
