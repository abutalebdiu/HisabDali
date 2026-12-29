{{-- M75.01, M75.02 One more who learns at a place: with the same fee or one of his own. Written by hand (batch 44). Needs what EduTuitionController::student gives. --}}
@php use App\Modules\Ledger\Support\Money; @endphp
<x-layouts.panel :title="__('tutor_tuitions.another')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.tutor_tuitions.show', $place) }}" class="btn-link !px-0">← {{ $place->name() }}</a></p>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('tutor_tuitions.another') }}</h1>
    @error('form')<p class="alert-error mb-3 max-w-2xl" role="alert">{{ $message }}</p>@enderror
    <form method="POST" action="{{ route('panel.tutor_tuitions.student.save', $place) }}" class="card max-w-2xl space-y-4" novalidate autocomplete="off">@csrf <input type="hidden" name="form_key" value="{{ is_string(old('form_key')) ? old('form_key') : $key }}">
        @include('edu_tutor::partials.student')
        <x-form.number name="fee" :label="__('tutor_tuitions.fields.fee')" :help="$fee === null ? null : __('tutor_tuitions.help.same_fee', ['sum' => Money::show($fee)])" class="!text-lg" />
        @include('edu_tutor::partials.first_month')
        @include('edu_students::partials.consent')
        <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary !py-3">{{ __('ui.save') }}</button><a href="{{ route('panel.tutor_tuitions.show', $place) }}" class="btn-secondary !py-3">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
