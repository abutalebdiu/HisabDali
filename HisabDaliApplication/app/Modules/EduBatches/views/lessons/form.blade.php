{{-- M74.01 A time of lessons: new, or another one from a day on. Written by hand (batch 43). Needs $batch, $lesson (or null), $first (day proposed), $teachers, $rooms. --}}
@php use App\Modules\EduBatches\Support\Lessons; use App\Modules\Operations\Support\ScheduleRules; $a = $lesson ? Lessons::more($lesson) : []; @endphp
<x-layouts.panel :title="__('coaching_batches.form.'.($lesson ? 'lesson_change' : 'lesson'))">
    <a href="{{ route('panel.coaching_batches.show', $batch) }}" class="btn-link !px-0">← {{ $batch->name() }}</a>
    <h1 class="mb-3 mt-1 text-xl font-semibold sm:text-2xl">{{ __('coaching_batches.form.'.($lesson ? 'lesson_change' : 'lesson')) }}</h1>
    @if ($lesson)<p class="mb-3 text-gray-600">{{ Lessons::text($lesson) }}</p>@endif
    <form method="POST" action="{{ $lesson ? route('panel.coaching_batches.lessons.update', $lesson) : route('panel.coaching_batches.lessons.store', $batch) }}" class="card max-w-2xl space-y-4" novalidate>
        @csrf
        @if ($lesson)@method('PUT')@endif
        @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
        @if ($lesson)<x-form.date name="starts_on" :label="__('coaching_batches.fields.lesson_from')" :value="$first" :help="__('coaching_batches.help.change')" required />@endif
        <x-form.checkboxes name="weekdays" :label="__('coaching_batches.fields.weekdays')" :options="array_combine(ScheduleRules::WEEKDAYS, array_map(fn ($d) => __('coaching_batches.weekdays.'.$d), ScheduleRules::WEEKDAYS))" :value="$lesson ? Lessons::weekdays($lesson) : []" required />
        <div class="grid grid-cols-2 gap-4">
            <x-form.text type="time" name="from" :label="__('coaching_batches.fields.from')" :value="$a['from'] ?? null" class="!py-3 text-lg" required />
            <x-form.text type="time" name="until" :label="__('coaching_batches.fields.until')" :value="$a['until'] ?? null" class="!py-3 text-lg" required />
        </div>
        <x-form.text name="room" :label="__('coaching_batches.fields.room')" :value="$a['room'] ?? null" :help="__('coaching_batches.help.room')" maxlength="40" list="lesson_rooms" />
        <datalist id="lesson_rooms">@foreach ($rooms as $r)<option value="{{ $r }}"></option>@endforeach</datalist>
        @if ($teachers === [])<p class="help">{{ __('coaching_batches.help.teacher_none') }} <a class="underline" href="{{ route('panel.coaching_teachers.create') }}">{{ __('coaching_teachers.new') }}</a></p>
        @else<x-form.select name="teacher" :label="__('coaching_batches.fields.teacher')" :options="$teachers" :value="$lesson?->party_id" />@endif
        @unless ($lesson)<x-form.date name="starts_on" :label="__('coaching_batches.fields.lesson_from')" :value="$first" required />@endunless
        <x-form.date name="ends_on" :label="__('coaching_batches.fields.lesson_until')" :value="$lesson?->ends_on?->format('Y-m-d')" :help="__('coaching_batches.help.lesson_until')" />
        @include('edu_batches::partials.ask')
        <div class="flex gap-2"><button type="submit" class="btn-primary !py-3">{{ __('coaching_batches.buttons.save') }}</button><a href="{{ route('panel.coaching_batches.show', $batch) }}" class="btn-secondary !py-3">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
