{{-- M75.01 The pages of students and places of a tutor. Needs $at. Added by hand (batch 44). --}}
<nav class="mb-4 flex gap-2 overflow-x-auto pb-1 print:hidden" aria-label="{{ __('tutor_tuitions.title') }}">
    @foreach (['places' => 'panel.tutor_tuitions.index', 'week' => 'panel.tutor_tuitions.week', 'index' => 'panel.tutor_students.index'] as $key => $page)<a href="{{ route($page) }}" @class(['shrink-0 rounded-full border px-3 py-1.5 text-sm', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $at === $key, 'border-gray-200 text-gray-700 hover:border-gray-300' => $at !== $key]) @if ($at === $key) aria-current="page" @endif>{{ __('edu_students.nav.'.$key) }}</a>@endforeach
</nav>
