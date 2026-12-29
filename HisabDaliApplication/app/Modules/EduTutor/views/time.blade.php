{{-- M75.01 Days and time at a place: one more, or another one from a day on. Written by hand (batch 44). Needs $place, $lesson (or null), $first. --}}
@php use App\Modules\EduBatches\Support\Lessons; $title = __('tutor_tuitions.steps.'.($lesson ? 'time_change' : 'time')); @endphp
<x-layouts.panel :title="$title">
    <p class="mb-2 text-sm"><a href="{{ route('panel.tutor_tuitions.show', $place) }}" class="btn-link !px-0">← {{ $place->name() }}</a></p>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    @if ($lesson)<p class="mb-3 text-gray-600">{{ Lessons::text($lesson) }}</p>@endif
    @error('form')<p class="alert-error mb-3 max-w-2xl" role="alert">{{ $message }}</p>@enderror
    <form method="POST" action="{{ $lesson ? route('panel.tutor_tuitions.times.update', $lesson) : route('panel.tutor_tuitions.times.store', $place) }}" class="card max-w-2xl space-y-4" novalidate>@csrf @if ($lesson)@method('PUT')@endif
        <x-form.date name="starts_on" :label="__('tutor_tuitions.fields.time_from')" :value="$first" required />
        @include('edu_tutor::partials.times')
        <div class="flex gap-2"><button type="submit" class="btn-primary !py-3">{{ __('ui.save') }}</button><a href="{{ route('panel.tutor_tuitions.show', $place) }}" class="btn-secondary !py-3">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
