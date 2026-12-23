{{-- M44.06 What is ahead, whom to tell, the settings. Needs $at (index, tell, settings). Added by hand (batch 28). --}}
@php $pages = \App\Support\Access\Access::allows('service.travel.reminder.manage') ? ['index', 'tell', 'settings'] : ['index', 'tell']; @endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('travel_reminders.title') }}">
    @foreach ($pages as $key)<a href="{{ route('panel.travel_reminders.'.$key) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-600 text-white' => $key === $at, 'border-gray-300 bg-white text-gray-800' => $key !== $at])>{{ __('travel_reminders.nav.'.$key) }}</a>@endforeach
</nav>
