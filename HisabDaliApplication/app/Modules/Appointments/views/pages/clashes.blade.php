{{-- M42.02 Bookings at a time when that person does not work. Needs $clashes (DayBoard::clashes). Added by hand (batch 26). --}}
@php use App\Modules\Appointments\Support\VisitWords; use App\Support\Access\Access; @endphp
<x-layouts.panel :title="__('appointments.clashes.title')">
    <a href="{{ route('panel.appointments.index') }}" class="btn-link !px-0">← {{ __('appointments.back_to_day') }}</a>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('appointments.clashes.title') }}</h1>
    <p class="mb-4 mt-1 max-w-3xl text-sm text-gray-600">{{ __('appointments.clashes.help') }}</p>
    @if ($clashes === [])
        <p class="card text-gray-600">{{ __('appointments.clashes.none') }}</p>
    @else
        <ul class="card divide-y divide-gray-100 !p-0">
            @foreach ($clashes as $one)
                <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                    <span><a href="{{ route('panel.appointments.show', $one['visit']) }}" class="font-medium hover:underline">{{ $one['visit']->name() }}</a><span class="block text-sm text-gray-700">{{ VisitWords::day($one['visit']->dayText()) }}, {{ VisitWords::time($one['visit']->starts_at) }} · {{ VisitWords::lines($one['visit']) }}</span><span class="block text-sm text-rose-700">{{ __('appointments.clashes.who', ['names' => $one['names']]) }}</span></span>
                    @if (Access::allows('service.salon.appointment.manage'))<a href="{{ route('panel.appointments.edit', $one['visit']) }}" class="btn-secondary">{{ __('appointments.steps.change') }}</a>@endif
                </li>
            @endforeach
        </ul>
    @endif
</x-layouts.panel>
