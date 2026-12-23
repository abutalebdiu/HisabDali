{{-- M42.02 A new booking (/panel/appointments/create). Needs what AppointmentController::create gives. Added by hand (batch 26). --}}
<x-layouts.panel :title="__('appointments.new')">
    <a href="{{ route('panel.appointments.index', ['day' => $day]) }}" class="btn-link !px-0">← {{ __('appointments.back_to_day') }}</a>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('appointments.new') }}</h1>
    <div class="max-w-3xl">
        @if ($services->isEmpty() || $staff->isEmpty())
            <div class="card"><p>{{ __('appointments.setup.'.($services->isEmpty() ? 'services' : 'staff')) }}</p>@if (Route::has('panel.salon_services.index'))<p class="mt-2"><a href="{{ route('panel.salon_services.index') }}" class="btn-secondary">{{ __('appointments.setup.go') }}</a></p>@endif</div>
        @else
            @include('appointments::appointments._form', ['action' => route('panel.appointments.store'), 'method' => 'POST', 'look' => route('panel.appointments.create'), 'visit' => null, 'planned' => true])
        @endif
    </div>
</x-layouts.panel>
