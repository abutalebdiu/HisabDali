{{-- M58.01 A calf born here: mother, day, female or male; the rest can wait. Needs $mothers, $mother, $today, $formKey, $breeding. Added by hand (batch 35). --}}
<x-layouts.panel :title="__('dairy_cows.new_calf')">
    <a href="{{ route('panel.dairy_cows.index') }}" class="btn-link !px-0">← {{ __('dairy_cows.title') }}</a>
    <h1 class="mb-3 text-xl font-semibold">{{ __('dairy_cows.new_calf') }}</h1>
    @if ($breeding)<p class="help mb-3 max-w-3xl">{{ __('dairy_cows.help.calving_page') }} <a class="underline" href="{{ route('panel.dairy_breeding.index') }}">{{ __('dairy_cows.nav.breeding') }}</a></p>@endif
    @if ($mothers === [])<p class="card max-w-xl text-gray-600">{{ __('dairy_cows.none') }}</p>
    @else
        <form method="POST" action="{{ route('panel.dairy_cows.calf.store') }}" enctype="multipart/form-data" class="max-w-3xl space-y-4" novalidate>@csrf
            <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
            @foreach (['form', 'form_key'] as $f)@error($f)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
            <section class="card space-y-4">
                <div class="grid gap-4 sm:grid-cols-2"><x-form.select name="mother" :label="__('dairy_cows.fields.mother_unit_id')" :options="$mothers" :value="$mother" required /><x-form.date name="born_on" :label="__('dairy_cows.fields.born_on')" :value="$today" :max="$today" required /></div>
                @include('dairy_cows::partials.radios', ['name' => 'sex', 'label' => __('dairy_cows.fields.sex'), 'options' => (array) __('dairy_cows.sexes'), 'value' => null, 'required' => true])
                <div><input type="hidden" name="fresh" value="0"><label class="flex items-start gap-2 text-sm"><input type="checkbox" name="fresh" value="1" class="mt-0.5 h-5 w-5" @checked(old('fresh', '1') === '1')> {{ __('dairy_cows.fields.fresh') }}</label><p class="help">{{ __('dairy_cows.help.fresh') }}</p></div>
            </section>
            <details class="card" @if ($errors->hasAny(['name', 'tag', 'breed', 'colour', 'father', 'birth_kg', 'notes', 'photo'])) open @endif><summary class="cursor-pointer font-semibold">{{ __('dairy_cows.parts.more') }}</summary>
                <div class="mt-3 grid gap-4 sm:grid-cols-2">
                    <x-form.text name="name" :label="__('dairy_cows.fields.name')" maxlength="100" :help="__('dairy_cows.help.calf_name')" /><x-form.text name="tag" :label="__('dairy_cows.fields.tag')" maxlength="40" />
                    <x-form.text name="breed" :label="__('dairy_cows.fields.breed')" maxlength="80" /><x-form.text name="colour" :label="__('dairy_cows.fields.colour')" maxlength="60" />
                    <x-form.text name="father" :label="__('dairy_cows.fields.father')" maxlength="120" /><x-form.number name="birth_kg" :label="__('dairy_cows.fields.birth_kg')" :decimals="1" />
                    <div><label for="photo" class="label">{{ __('dairy_cows.fields.photo') }}</label><input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp" class="input">@error('photo')<p class="error">{{ $message }}</p>@enderror</div>
                    <div class="sm:col-span-2"><x-form.textarea name="notes" :label="__('dairy_cows.fields.notes')" maxlength="500" /></div>
                </div>
            </details>
            <button type="submit" class="btn-primary w-full justify-center sm:w-auto">{{ __('ui.save') }}</button>
        </form>
    @endif
</x-layouts.panel>
