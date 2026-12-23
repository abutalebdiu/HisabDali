{{-- M27.03 Writing a draft (/admin/farm_knowledge/create and /edit). Needs $entry, $crops (id => name). Without javascript all subjects' boxes show. Added by hand (batch 25). --}}
@php
    use App\Modules\FarmKnowledge\Models\KnowledgeEntry; use App\Modules\FarmKnowledge\Models\KnowledgeTreatment; use App\Modules\FarmKnowledge\Support\KnowledgeSettings;
    $words = fn (string $list, array $keys) => collect($keys)->mapWithKeys(fn ($k) => [$k => __('farm_knowledge.'.$list.'.'.$k)])->all();
    // So many rows as there are, or were typed, and two empty ones.
    $rows = function (string $key, int $have): int {
        $typed = is_array(old($key)) && old($key) !== [] ? 1 + max(array_map(intval(...), array_keys(old($key)))) : 0;

        return min((int) KnowledgeSettings::get($key.'_max'), max($have + 2, $typed));
    };
    $treatments = $entry->exists ? $entry->treatments->values() : collect();
    $per = $words('per', array_values(array_unique(array_merge(...array_values(KnowledgeTreatment::PER)))));
@endphp
<x-layouts.admin :title="__('farm_knowledge.admin.'.($entry->exists ? 'edit' : 'new'))">
    @include('farm_knowledge::admin.nav', ['active' => 'list'])
    <h1 class="text-xl font-semibold">{{ $entry->exists ? $entry->name() : __('farm_knowledge.admin.new') }}</h1>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('farm_knowledge.admin.form_help') }}</p>
    @error('state')<p class="alert-error mb-4" role="alert">{{ $message }}</p>@enderror
    @if ($entry->back_note)<p class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('farm_knowledge.admin.back_note', ['note' => $entry->back_note]) }}</p>@endif
    <form method="POST" action="{{ $entry->exists ? route('admin.farm_knowledge.update', $entry) : route('admin.farm_knowledge.store') }}" class="max-w-4xl space-y-4" novalidate>
        @csrf
        @if ($entry->exists)@method('PUT')<input type="hidden" name="rev" value="{{ $entry->rev }}">@endif
        <section class="card grid gap-4 sm:grid-cols-2">
            <x-form.select name="subject" :label="__('farm_knowledge.fields.subject')" :options="$words('subjects', KnowledgeEntry::SUBJECTS)" :value="$entry->subject ?? 'crop'" required />
            <x-form.select name="kind" :label="__('farm_knowledge.fields.kind')" :options="$words('kinds', KnowledgeEntry::KINDS)" :value="$entry->kind ?? 'disease'" required />
            <x-form.text name="name_bn" :label="__('farm_knowledge.fields.name_bn')" :value="$entry->name_bn" maxlength="120" required />
            <x-form.text name="name_en" :label="__('farm_knowledge.fields.name_en')" :value="$entry->name_en" maxlength="120" required />
            <div class="sm:col-span-2"><x-form.text name="local_names" :label="__('farm_knowledge.fields.local_names')" :value="$entry->local_names" maxlength="300" :help="__('farm_knowledge.admin.local_help')" /></div>
            <div class="sm:col-span-2" data-subject="crop"><x-form.checkboxes name="crop_ids" :label="__('farm_knowledge.fields.crop_ids')" :options="$crops" :value="$entry->exists ? $entry->crops->modelKeys() : []" :help="__('farm_knowledge.admin.crop_help')" /></div>
            <div class="sm:col-span-2" data-subject="animal"><x-form.checkboxes name="animal_kinds" :label="__('farm_knowledge.fields.animal_kinds')" :options="$words('animals', KnowledgeEntry::ANIMALS)" :value="$entry->animal_kinds" :help="__('farm_knowledge.admin.animal_help')" /></div>
        </section>

        <section class="card">
            <h2 class="font-semibold">{{ __('farm_knowledge.fields.signs') }}</h2>
            <p class="help mb-3">{{ __('farm_knowledge.admin.signs_help') }}</p>
            @foreach (KnowledgeEntry::PARTS as $subject => $parts)
                <div class="mb-4" data-subject="{{ $subject }}">
                    <p class="mb-2 text-sm font-medium text-gray-600">{{ __('farm_knowledge.admin.signs_for', ['subject' => __('farm_knowledge.subjects.'.$subject)]) }}</p>
                    <div class="grid gap-3">@foreach ($parts as $part)<x-form.textarea :name="'signs['.$part.']'" :label="__('farm_knowledge.parts.'.$part)" :value="$entry->signs[$part] ?? null" rows="2" maxlength="1000" />@endforeach</div>
                </div>
            @endforeach
            <x-form.textarea name="looks_like" :label="__('farm_knowledge.fields.looks_like')" :value="$entry->looks_like" maxlength="2000" />
        </section>

        <section class="card grid gap-4">
            <x-form.textarea name="first_steps" :label="__('farm_knowledge.fields.first_steps')" :value="$entry->first_steps" rows="5" maxlength="3000" />
            <x-form.textarea name="see_somebody" :label="__('farm_knowledge.fields.see_somebody')" :value="$entry->see_somebody" rows="2" maxlength="1000" />
            <x-form.textarea name="prevention" :label="__('farm_knowledge.fields.prevention')" :value="$entry->prevention" rows="4" maxlength="3000" />
            <x-form.checkboxes name="months" :label="__('farm_knowledge.fields.months')" :options="$words('month', range(1, 12))" :value="$entry->months" />
            <x-form.textarea name="weather" :label="__('farm_knowledge.fields.weather')" :value="$entry->weather" rows="2" maxlength="500" />
        </section>

        <section class="card">
            <h2 class="font-semibold">{{ __('farm_knowledge.treatments') }}</h2>
            <p class="help mb-3">{{ __('farm_knowledge.admin.treatments_help') }} {{ __('farm_knowledge.admin.rows_help') }}</p>
            @error('treatments')<p class="error">{{ $message }}</p>@enderror
            @for ($i = 0; $i < $rows('treatments', $treatments->count()); $i++)
                @php $t = $treatments->get($i); $n = 'treatments['.$i.']'; @endphp
                <fieldset class="mb-4 grid gap-3 rounded-lg border border-gray-200 p-3 sm:grid-cols-4">
                    <legend class="px-1 text-sm font-medium text-gray-600">{{ __('farm_knowledge.admin.row', ['number' => App\Support\Display::number($i + 1)]) }}</legend>
                    <x-form.select :name="$n.'[is_medicine]'" :label="__('farm_knowledge.treatment.is_medicine')" :options="$words('medicine', ['1', '0'])" :value="$t === null || $t->is_medicine ? '1' : '0'" />
                    <x-form.text :name="$n.'[ingredient]'" :label="__('farm_knowledge.treatment.ingredient')" :value="$t?->ingredient" maxlength="160" />
                    <x-form.text :name="$n.'[group_name]'" :label="__('farm_knowledge.treatment.group_name')" :value="$t?->group_name" maxlength="160" />
                    <x-form.select :name="$n.'[registered]'" :label="__('farm_knowledge.treatment.registered')" :options="['' => '', ...$words('yes_no', ['1', '0'])]" :value="$t?->registered === null ? '' : ($t->registered ? '1' : '0')" />
                    <x-form.number :name="$n.'[dose_from]'" :label="__('farm_knowledge.treatment.dose_from')" :value="$t?->dose_from === null ? null : (float) $t->dose_from" />
                    <x-form.number :name="$n.'[dose_to]'" :label="__('farm_knowledge.treatment.dose_to')" :value="$t?->dose_to === null ? null : (float) $t->dose_to" />
                    <x-form.select :name="$n.'[dose_unit]'" :label="__('farm_knowledge.treatment.dose_unit')" :options="['' => ''] + $words('units', KnowledgeTreatment::UNITS)" :value="$t?->dose_unit" />
                    <x-form.select :name="$n.'[dose_per]'" :label="__('farm_knowledge.treatment.dose_per')" :options="['' => ''] + $per" :value="$t?->dose_per" />
                    <div data-subject="crop"><x-form.number :name="$n.'[water_litre]'" :label="__('farm_knowledge.treatment.water_litre')" :value="$t?->water_litre === null ? null : (float) $t->water_litre" /></div>
                    <div data-subject="crop"><x-form.select :name="$n.'[water_per]'" :label="__('farm_knowledge.treatment.water_per')" :options="['' => ''] + $words('per', KnowledgeTreatment::AREAS)" :value="$t?->water_per" /></div>
                    @foreach (['times_max', 'gap_days'] as $f)<x-form.number :name="$n.'['.$f.']'" :label="__('farm_knowledge.treatment.'.$f)" :value="$t?->$f" :decimals="0" />@endforeach
                    <div data-subject="crop fish"><x-form.number :name="$n.'[wait_harvest]'" :label="__('farm_knowledge.treatment.wait_harvest')" :value="$t?->wait_harvest" :decimals="0" /></div>
                    @foreach (['wait_milk', 'wait_meat', 'wait_eggs'] as $f)<div data-subject="animal"><x-form.number :name="$n.'['.$f.']'" :label="__('farm_knowledge.treatment.'.$f)" :value="$t?->$f" :decimals="0" /></div>@endforeach
                    <div class="sm:col-span-4"><x-form.textarea :name="$n.'[safety]'" :label="__('farm_knowledge.treatment.safety')" :value="$t?->safety" rows="2" maxlength="1000" /></div>
                </fieldset>
            @endfor
        </section>

        <section class="card">
            <h2 class="font-semibold">{{ __('farm_knowledge.fields.sources') }}</h2>
            <p class="help mb-3">{{ __('farm_knowledge.admin.rows_help') }}</p>
            @error('sources')<p class="error">{{ $message }}</p>@enderror
            @for ($i = 0; $i < $rows('sources', count($entry->sources)); $i++)
                @php $s = $entry->sources[$i] ?? []; $n = 'sources['.$i.']'; @endphp
                <div class="mb-3 grid gap-3 border-b border-gray-100 pb-3 sm:grid-cols-4">
                    @foreach (['org' => 160, 'title' => 200] as $f => $max)<x-form.text :name="$n.'['.$f.']'" :label="__('farm_knowledge.source.'.$f)" :value="$s[$f] ?? null" :maxlength="$max" />@endforeach
                    <x-form.text :name="$n.'[year]'" :label="__('farm_knowledge.source.year')" :value="isset($s['year']) ? App\Support\Display::number($s['year']) : null" inputmode="numeric" maxlength="4" />
                    <x-form.text :name="$n.'[url]'" type="url" :label="__('farm_knowledge.source.url')" :value="$s['url'] ?? null" maxlength="300" />
                </div>
            @endfor
        </section>
        @if ($entry->version > 1)<section class="card"><x-form.textarea name="change_note" :label="__('farm_knowledge.fields.change_note')" :value="$entry->change_note" rows="2" maxlength="300" required /></section>@endif
        <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('ui.save') }}</button><a href="{{ $entry->exists ? route('admin.farm_knowledge.show', $entry) : route('admin.farm_knowledge.index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
    <script>
        (function () {
            var pick = document.getElementById('subject');
            function show() { document.querySelectorAll('[data-subject]').forEach(function (box) { box.hidden = box.dataset.subject.split(' ').indexOf(pick.value) < 0; }); }
            if (pick) { pick.addEventListener('change', show); show(); }
        })();
    </script>
</x-layouts.admin>
