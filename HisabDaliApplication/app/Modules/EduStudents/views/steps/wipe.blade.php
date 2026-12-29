{{-- M73.01, M74.02 The name is taken off for good. Needs $student, $owes. Added by hand (batch 43). --}}
<x-layouts.panel :title="$w('edu_students.steps.wipe')">
    @include('edu_students::partials.head', ['title' => $w('edu_students.steps.wipe')])
    @if ($owes)<p class="card max-w-2xl text-amber-900">{{ $w('edu_students.errors.wipe_owed') }}</p>
    @else
        <form method="POST" action="{{ $to('wipe.save', $student) }}" class="card max-w-2xl space-y-4" novalidate>@csrf
            <p class="text-sm text-gray-700">{{ $w('edu_students.wipe.words', ['n' => \App\Modules\EduStudents\Support\EduSettings::num($student->number)]) }}</p>
            @if ($student->relation === 'self')<p class="text-sm text-amber-900">{{ $w('edu_students.wipe.self') }}</p>@endif
            <x-form.select name="why" :label="$w('edu_students.fields.why')" :options="$w('edu_students.wipe.why')" required />
            <label class="flex items-start gap-2"><input type="checkbox" name="sure" value="1" class="mt-0.5 h-5 w-5 rounded border-gray-300 text-emerald-600"> <span>{{ $w('edu_students.wipe.sure') }}</span></label>@error('sure')<p class="error" role="alert">{{ $message }}</p>@enderror
            <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary">{{ $w('edu_students.steps.wipe') }}</button><a href="{{ $to('show', $student) }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
        </form>
    @endif
</x-layouts.panel>
