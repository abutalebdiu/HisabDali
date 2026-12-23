{{-- M47.01 Add or change a project. Needs $project, $clients, $members, $memberList, $people, $peopleList, $formKey. Added by hand (batch 29). --}}
@php
    use App\Modules\FreeProjects\Models\FreeProject; use App\Modules\FreeProjects\Support\FreeSettings; use App\Modules\FreeProjects\Support\Fx;
    $new = ! $project->exists; $title = $new ? __('free_projects.new') : __('free_projects.edit_title', ['name' => $project->name]);
    $f = fn (string $k) => __('free_projects.fields.'.$k); $h = fn (string $k) => __('free_projects.help.'.$k); $price = $project->kind === FreeProject::HOURLY ? $project->hour_minor : $project->price_minor;
    $kinds = collect(FreeProject::KINDS)->mapWithKeys(fn ($k) => [$k => __('free_projects.kinds.'.$k)])->all(); $sources = collect(FreeSettings::get('sources'))->mapWithKeys(fn ($s) => [$s => __('free_projects.sources.'.$s)])->all();
@endphp
<x-layouts.panel :title="$title">
    <p class="mb-2 text-sm"><a href="{{ $new ? route('panel.free_projects.index') : route('panel.free_projects.show', $project) }}" class="btn-link !px-0">← {{ $new ? __('free_projects.title') : $project->name }}</a></p>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    <form method="POST" action="{{ $new ? route('panel.free_projects.store') : route('panel.free_projects.update', $project) }}" class="max-w-3xl space-y-4" novalidate>
        @csrf @if ($new)<input type="hidden" name="form_key" value="{{ $formKey }}">@else @method('PUT') @endif
        <section class="card grid gap-4 sm:grid-cols-2">
            <div class="sm:col-span-2"><x-form.text name="name" :label="$f('name')" :value="$project->name" required maxlength="120" :help="$h('name')" /></div>
            <div class="sm:col-span-2 space-y-3">
                @if ($clients !== [])<x-form.select name="party_id" :label="$f('party_id')" :options="$clients" :value="$project->party_id" />@endif
                <details @if ($clients === [] || filled(old('client_name')) || $errors->hasAny(['client_name', 'client_mobile', 'same_person', 'email', 'country'])) open @endif><summary class="cursor-pointer py-1 text-sm font-medium text-emerald-800">+ {{ __('free_projects.form.new_client') }}</summary>
                    <div class="mt-2 grid gap-3 sm:grid-cols-2"><x-form.text name="client_name" :label="$f('client_name')" maxlength="100" /><x-form.mobile name="client_mobile" :label="$f('client_mobile')" /><x-form.text name="country" :label="$f('country')" maxlength="60" /><x-form.text name="email" type="email" :label="$f('email')" maxlength="150" /></div>
                    <p class="help">{{ $h('client_name') }}</p>
                    @if ($errors->has('same_person') || old('same_person'))<div class="mt-2">@error('same_person')<p class="error">{{ $message }}</p>@enderror<x-form.checkbox name="same_person" :label="__('free_projects.form.same_yes')" /></div>@endif
                </details>
            </div>
            <x-form.select name="kind" :label="$f('kind')" :options="$kinds" :value="$project->kind" required /><x-form.select name="currency" :label="$f('currency')" :options="Fx::options()" :value="$project->currency" required />
            @if ($price === null)<x-form.number name="price" :label="$f('price')" :help="$h('price')" />
            @else<div class="text-sm"><p class="label">{{ $f('price') }}</p><p class="font-semibold tabular-nums">{{ $project->priceText() }}</p><p class="help">{{ $h('price_fixed') }}</p></div>@endif
            <div class="space-y-3"><x-form.select name="source" :label="$f('source')" :options="$sources" :value="$project->source" required />@if (old('source', $project->source) === 'other' || $errors->has('source_words'))<x-form.text name="source_words" :label="$f('source_words')" :value="$project->source_words" maxlength="60" />@else<details><summary class="cursor-pointer text-sm text-emerald-800">{{ $f('source_words') }}</summary><x-form.text name="source_words" :value="$project->source_words" maxlength="60" :aria-label="$f('source_words')" /></details>@endif</div>
            <x-form.date name="starts_on" :label="$f('starts_on')" :value="$project->starts_on?->toDateString()" required /><x-form.date name="ends_on" :label="$f('ends_on')" :value="$project->ends_on?->toDateString()" />
            @if ($new)<div class="sm:col-span-2"><x-form.checkbox name="started" :label="$f('started')" :checked="true" :help="$h('started')" /></div>@endif
        </section>
        <details class="card" @if (! $new || $errors->hasAny(['members', 'people', 'cap', 'notes'])) open @endif><summary class="cursor-pointer font-semibold">{{ __('free_projects.form.more') }}</summary>
            <div class="mt-3 grid gap-4 sm:grid-cols-2">
                <x-form.checkboxes name="members" :label="$f('members')" :options="$memberList" :value="$members" />
                @if ($peopleList !== [])<x-form.checkboxes name="people" :label="$f('people')" :options="$peopleList" :value="$people" :help="$h('people')" />@endif
                <x-form.number name="cap" :decimals="0" :label="$f('cap')" :value="$project->cap_minutes === null ? null : intdiv($project->cap_minutes, 60)" :help="$h('cap')" />
                <div class="sm:col-span-2"><x-form.textarea name="notes" :label="$f('notes')" :value="$project->notes" rows="3" maxlength="1000" :help="$h('notes')" /></div>
            </div>
        </details>
        <button type="submit" class="btn-primary w-full !py-3 sm:w-auto">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
