{{-- M84.05 On the page of a vehicle: its next services. Needs $vehicle. Added by hand (batch 47). --}}
@php
    use App\Modules\GarageReminders\Controllers\GarageReminderController; use App\Modules\GarageReminders\Support\Meters; use App\Modules\GarageReminders\Support\Reminders; use App\Support\Access\Access;
    $maySee = Access::allows('service.garage.reminder.view'); $services = $maySee ? Reminders::ofVehicle($vehicle) : collect(); $last = $services->isEmpty() ? null : (Meters::last([(string) $vehicle->getKey()])[(string) $vehicle->getKey()] ?? null);
@endphp
@if ($maySee)
    <section class="card mt-4 text-sm print:hidden"><div class="flex flex-wrap items-center justify-between gap-2"><h2 class="font-semibold">{{ __('garage_reminders.vehicle.title') }}</h2>@if (Access::allowsAny(GarageReminderController::WORKS))<a href="{{ route('panel.garage_reminders.create', ['vehicle' => $vehicle->getKey()]) }}" class="btn-link">+ {{ __('garage_reminders.new') }}</a>@endif</div>
        @if ($services->isEmpty())<p class="text-gray-600">{{ __('garage_reminders.vehicle.none') }}</p>
        @else<ul class="divide-y divide-gray-100">@foreach ($services as $row)<li class="py-2"><a href="{{ route('panel.garage_reminders.show', $row) }}" class="font-medium underline decoration-gray-300">{{ $row->work }}</a>@include('garage_reminders::partials.when')</li>@endforeach</ul>@endif
    </section>
@endif
