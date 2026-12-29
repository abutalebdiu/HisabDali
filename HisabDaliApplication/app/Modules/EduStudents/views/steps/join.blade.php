{{-- M74.02 One more batch. Needs $student, $groups, $sizes, $today. Added by hand (batch 43). --}}
@php $there = $student->current->pluck('group_id')->all(); @endphp
<x-layouts.panel :title="$w('edu_students.steps.join')">
    @include('edu_students::partials.head', ['title' => $w('edu_students.steps.join')])
    <form method="POST" action="{{ $to('join.save', $student) }}" class="card max-w-2xl space-y-4" novalidate>@csrf
        <x-form.select name="group" :label="$w('edu_students.fields.to.'.$house)" :options="$groups->reject(fn ($g) => in_array((string) $g->getKey(), $there, true))->mapWithKeys(fn ($g) => [(string) $g->getKey() => $g->label()])" required />
        <x-form.date name="day" :label="$w('edu_students.fields.from_day')" :value="$today" required />@unless ($house === 'tutor')<x-form.number name="roll" :label="$w('edu_students.fields.roll')" :decimals="0" />@endunless
        @include('edu_students::partials.over')
        <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button><a href="{{ $to('show', $student) }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
