{{-- M84.05 The tabs of next services, warranties and SMS. $at: days, warranties, back, terms or sms. Added by hand (batch 47). --}}
@php
    use App\Support\Access\Access;
    $tabs = ['days' => ['panel.garage_reminders.index', 'service.garage.reminder.view'], 'warranties' => ['panel.garage_warranties.index', 'service.garage.reminder.view'], 'back' => ['panel.garage_warranties.back', 'service.garage.reminder.view'], 'terms' => ['panel.garage_warranty_terms.index', 'service.garage.reminder.view'], 'sms' => ['panel.garage_sms.settings', 'service.garage.reminder.manage']];
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('garage_reminders.title') }}">
    @foreach ($tabs as $key => [$route, $may])
        @if (Access::allows($may))<a href="{{ route($route) }}" @if (($at ?? null) === $key) aria-current="page" @endif @class(['rounded-full border px-4 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => ($at ?? null) === $key, 'border-gray-200 bg-white text-gray-600' => ($at ?? null) !== $key])>{{ __('garage_reminders.nav.'.$key) }}</a>@endif
    @endforeach
</nav>
