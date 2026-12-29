{{-- M75.01, M75.02 Name and fee date of a place, and whether a reminder may go out for it. Started from "php artisan hisab:crud tutor_tuitions", changed by hand (batch 44). Needs $place. --}}
<x-layouts.panel :title="__('ui.edit_item', ['item' => __('tutor_tuitions.singular')])">
    <p class="mb-2 text-sm"><a href="{{ route('panel.tutor_tuitions.show', $place) }}" class="btn-link !px-0">← {{ $place->name() }}</a></p>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('tutor_tuitions.steps.edit') }}</h1>
    @error('form')<p class="alert-error mb-3 max-w-2xl" role="alert">{{ $message }}</p>@enderror
    <form method="POST" action="{{ route('panel.tutor_tuitions.update', $place) }}" class="card max-w-2xl space-y-4" novalidate>@csrf @method('PUT')
        <x-form.text name="place" :label="__('tutor_tuitions.fields.name')" :help="__('tutor_tuitions.help.name')" :value="$place->group->name" required maxlength="60" autocomplete="off" />
        @include('edu_tutor::partials.fee_date')
        <p class="help">{{ __('tutor_tuitions.help.new_date') }}</p>
        <x-form.checkbox name="remind" :label="__('tutor_tuitions.fields.remind')" :checked="$place->remind" :help="__('tutor_tuitions.help.remind')" />
        <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button><a href="{{ route('panel.tutor_tuitions.show', $place) }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
