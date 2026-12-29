{{-- M73.01, M74.02 To another class, section or batch from a day on. Needs $student, $groups, $sizes, $today. Added by hand (batch 43). --}}
@php $now = $student->current; @endphp
<x-layouts.panel :title="$w('edu_students.steps.move.'.$house)">
    @include('edu_students::partials.head', ['title' => $w('edu_students.steps.move.'.$house)])
    <form method="POST" action="{{ $to('move.save', $student) }}" class="card max-w-2xl space-y-4" novalidate>@csrf
        @if ($now->count() === 1)<input type="hidden" name="from" value="{{ $now->first()->group_id }}">@else<x-form.select name="from" :label="$w('edu_students.fields.from')" :options="$now->mapWithKeys(fn ($e) => [$e->group_id => $e->group->label()])" required />@endif
        <x-form.select name="group" :label="$w('edu_students.fields.to.'.$house)" :options="$groups->mapWithKeys(fn ($g) => [(string) $g->getKey() => $g->label()])" required />
        <x-form.date name="day" :label="$w('edu_students.fields.from_day')" :value="$today" required />
        <div class="grid grid-cols-2 gap-3">@unless ($house === 'tutor')<x-form.number name="roll" :label="$w('edu_students.fields.roll_new')" :decimals="0" />@endunless @if ($school)<x-form.number name="year" :label="$w('edu_students.fields.year')" :value="$now->first()->year" :decimals="0" />@endif</div>
        @include('edu_students::partials.over')
        <p class="help">{{ $w('edu_students.help.move') }}</p>
        <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button><a href="{{ $to('show', $student) }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
