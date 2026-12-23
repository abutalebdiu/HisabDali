{{-- M42.06 Links between the list, the rules and the count. Needs $at (key of the page). Added by hand (batch 26). --}}
@php $links = ['index' => 'panel.salon_reminders.index'] + (\App\Support\Access\Access::allows(\App\Modules\SalonReminders\Controllers\SalonReminderController::RULES) ? ['rules' => 'panel.salon_reminders.rules', 'report' => 'panel.salon_reminders.report'] : []); @endphp
@if (count($links) > 1)
    <nav class="mb-4 flex flex-wrap gap-2 text-sm" aria-label="{{ __('panel.menu.salon_reminders') }}">
        @foreach ($links as $key => $route)
            <a href="{{ route($route) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('salon_reminders.nav.'.$key) }}</a>
        @endforeach
    </nav>
@endif
