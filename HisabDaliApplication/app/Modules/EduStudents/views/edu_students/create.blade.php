{{-- M73.01, M74.02 Admission: one page, the consent at the end. Needs $groups, $sizes, $group, $guardian (one who is written already) and $brothers, $today, $key. Added by hand (batch 43). --}}
<x-layouts.panel :title="__('edu_students.admit')">
    <p class="mb-2 text-sm"><a href="{{ $to('index') }}" class="btn-link !px-0">← {{ __('edu_students.title') }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('edu_students.admit') }}</h1>
    <p class="mb-4 max-w-2xl text-sm text-gray-600">{{ __('edu_students.admit_help') }}</p>
    @error('form')<p class="alert-error mb-3 max-w-2xl" role="alert">{{ $message }}</p>@enderror
    <form method="POST" action="{{ $to('store') }}" class="card max-w-2xl space-y-4" novalidate autocomplete="off">@csrf <input type="hidden" name="form_key" value="{{ is_string(old('form_key')) ? old('form_key') : $key }}">
        <x-form.text name="name" :label="__('edu_students.fields.name')" required maxlength="100" autocomplete="off" />
        @include('edu_students::partials.place')
        <x-form.date name="on" :label="__('edu_students.fields.on')" :value="$today" required />
        @if ($guardian !== null)
            <div class="rounded-lg bg-gray-50 px-3 py-2"><input type="hidden" name="party_id" value="{{ $guardian->getKey() }}"><p>{{ __('edu_students.fields.guardian_name') }}: <strong>{{ $guardian->name }}</strong></p><p class="text-sm text-gray-600">{{ __('edu_students.brothers') }}: {{ $brothers->map(fn ($s) => $s->label())->implode(', ') }}</p><a href="{{ $to('create') }}" class="btn-link !px-0 text-sm">{{ __('edu_students.other_guardian') }}</a></div>
            <x-form.select name="relation" :label="__('edu_students.fields.relation')" :value="$brothers->first()?->relation === 'self' ? 'guardian' : $brothers->first()?->relation" :options="\Illuminate\Support\Arr::only(__('edu_students.relations'), ['father', 'mother', 'guardian'])" required />
            @error('party_id')<p class="error" role="alert">{{ $message }}</p>@enderror
        @else
            @include('edu_students::partials.guardian')
        @endif
        @include('edu_students::partials.consent')
        <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary">{{ __('edu_students.admit_do') }}</button><a href="{{ $to('index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
