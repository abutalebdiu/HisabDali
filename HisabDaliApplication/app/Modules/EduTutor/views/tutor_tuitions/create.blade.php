{{-- M75.01, M75.02 A new place with its first student, the days, the fee and the consent, on one page and written in one press. Written by hand (batch 44). Needs what EduTuitionController::create gives. --}}
<x-layouts.panel :title="__('tutor_tuitions.new')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.tutor_tuitions.index') }}" class="btn-link !px-0">← {{ __('tutor_tuitions.title') }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('tutor_tuitions.new') }}</h1>
    <p class="mb-4 max-w-2xl text-sm text-gray-600">{{ __('tutor_tuitions.help.new') }}</p>
    @error('form')<p class="alert-error mb-3 max-w-2xl" role="alert">{{ $message }}</p>@enderror
    <form method="POST" action="{{ route('panel.tutor_tuitions.store') }}" class="card max-w-2xl space-y-4" novalidate autocomplete="off">@csrf <input type="hidden" name="form_key" value="{{ is_string(old('form_key')) ? old('form_key') : $key }}">
        <h2 class="font-semibold">{{ __('tutor_tuitions.parts.student') }}</h2>
        @include('edu_tutor::partials.student')
        <h2 class="border-t border-gray-100 pt-4 font-semibold">{{ __('tutor_tuitions.parts.days') }}</h2>
        <x-form.text name="place" :label="__('tutor_tuitions.fields.name')" :help="__('tutor_tuitions.help.name')" required maxlength="60" autocomplete="off" />
        @include('edu_tutor::partials.times', ['lesson' => null])
        <h2 class="border-t border-gray-100 pt-4 font-semibold">{{ __('tutor_tuitions.parts.fee') }}</h2>
        <x-form.number name="fee" :label="__('tutor_tuitions.fields.fee')" class="!text-lg" required />
        @include('edu_tutor::partials.fee_date', ['place' => null])
        @include('edu_tutor::partials.first_month')
        @include('edu_students::partials.consent')
        <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary !py-3">{{ __('ui.save') }}</button><a href="{{ route('panel.tutor_tuitions.index') }}" class="btn-secondary !py-3">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
