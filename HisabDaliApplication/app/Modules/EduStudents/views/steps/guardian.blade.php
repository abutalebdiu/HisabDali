{{-- M73.01, M74.02 Another guardian, with his own consent. Needs $student. Added by hand (batch 43). --}}
<x-layouts.panel :title="$w('edu_students.steps.guardian')">
    @include('edu_students::partials.head', ['title' => $w('edu_students.steps.guardian')])
    <p class="mb-3 max-w-2xl text-sm text-gray-700">{{ $w('edu_students.help.guardian_new', ['name' => $student->party?->name]) }}</p>
    <form method="POST" action="{{ $to('guardian.save', $student) }}" class="card max-w-2xl space-y-4" novalidate autocomplete="off">@csrf
        @include('edu_students::partials.guardian')
        @include('edu_students::partials.consent')
        <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button><a href="{{ $to('show', $student) }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
