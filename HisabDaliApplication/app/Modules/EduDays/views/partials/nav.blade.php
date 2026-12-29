{{-- M74.03 The tabs of the attendance. $at: today, sheet or extra. Added by hand (batch 44). --}}
@php use App\Support\Access\Access; $tabs = ['today' => 'panel.coaching_days.index', 'sheet' => 'panel.coaching_days.sheet'] + (Access::allows('education.coaching.presence.record') ? ['extra' => 'panel.coaching_days.extra'] : []); @endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('edu_days.nav.label') }}">
    @foreach ($tabs as $key => $route)
        <a href="{{ route($route) }}" @if (($at ?? null) === $key) aria-current="page" @endif @class(['rounded-full border px-4 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => ($at ?? null) === $key, 'border-gray-200 bg-white text-gray-600' => ($at ?? null) !== $key])>{{ __('edu_days.nav.'.$key) }}</a>
    @endforeach
</nav>
