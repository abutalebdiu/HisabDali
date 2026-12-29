{{-- M73.01, M74.02 The pages of students. Needs $at, $house, $to, $manage, $school. Added by hand (batch 43). --}}
@php $links = array_filter(['index' => $to('index'), 'classes' => $school ? route('panel.school_classes.index') : null, 'places' => $house === 'tutor' ? route('panel.tutor_tuitions.index') : null, 'week' => $house === 'tutor' ? route('panel.tutor_tuitions.week') : null, 'many' => $manage && $house !== 'tutor' ? $to('many') : null, 'up' => $manage && $school ? $to('up') : null, 'names' => $manage && ($house !== 'tutor' || $at === 'names') ? $to('names') : null]); @endphp
<nav class="mb-4 flex gap-2 overflow-x-auto pb-1 print:hidden" aria-label="{{ $w('edu_students.title') }}">
    @foreach ($links as $key => $href)<a href="{{ $href }}" @class(['shrink-0 rounded-full border px-3 py-1.5 text-sm', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $at === $key, 'border-gray-200 text-gray-700 hover:border-gray-300' => $at !== $key]) @if ($at === $key) aria-current="page" @endif>{{ $w('edu_students.nav.'.$key) }}</a>@endforeach
</nav>
@error('form')<p class="alert-error mb-3 max-w-3xl" role="alert">{{ $message }}</p>@enderror
