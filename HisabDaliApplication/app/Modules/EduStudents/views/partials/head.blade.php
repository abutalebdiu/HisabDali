{{-- M73.01, M74.02 Top of a page about one student: back, title, who. Needs $student, $title, $to. Added by hand (batch 43). --}}
<p class="mb-2 text-sm"><a href="{{ $to('show', $student) }}" class="btn-link !px-0">← {{ $student->label() }}</a></p>
<h1 class="text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
<p class="mb-4 text-sm text-gray-600">{{ implode(' · ', array_filter([$student->label(), \App\Modules\EduStudents\Support\StudentList::places($student)])) }}</p>
@error('form')<p class="alert-error mb-3 max-w-2xl" role="alert">{{ $message }}</p>@enderror
