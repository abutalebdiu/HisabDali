<?php

namespace App\Modules\FarmKnowledge\Requests;

use App\Http\Requests\FormRequest;
use App\Models\Crop;
use App\Modules\FarmKnowledge\Models\KnowledgeEntry;
use App\Modules\FarmKnowledge\Models\KnowledgeTreatment;
use App\Modules\FarmKnowledge\Support\DoseWords;
use App\Modules\FarmKnowledge\Support\KnowledgeSettings;
use App\Modules\FarmKnowledge\Support\Reckoner;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * M27.03 An entry as a draft: only names, subject and kind must be there, the rest is asked for before the check
 * (Entries::missing). What is filled in must be right, and no dose may stand in free words. Added by hand (batch 25).
 */
class KnowledgeEntryRequest extends FormRequest
{
    private const COUNTS = ['times_max', 'gap_days', 'wait_harvest', 'wait_milk', 'wait_meat', 'wait_eggs'];

    private const FREE = ['looks_like', 'weather', 'first_steps', 'prevention', 'see_somebody'];

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['rev', 'months.*', 'sources.*.year', 'treatments.*.dose_from', 'treatments.*.dose_to', 'treatments.*.water_litre', ...array_map(fn (string $f) => 'treatments.*.'.$f, self::COUNTS)];
    }

    protected function textFields(): array
    {
        return ['name_bn', 'name_en', 'local_names', 'change_note', 'signs.*', ...self::FREE, 'sources.*.org', 'sources.*.title', 'sources.*.url', 'treatments.*.ingredient', 'treatments.*.group_name', 'treatments.*.safety'];
    }

    /** Empty rows of the two tables are not rows. */
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        // The keys stay, so that an error stands beside the row that was typed.
        $rows = fn (string $key, array $but = []) => array_filter((array) $this->input($key), fn ($row) => is_array($row) && array_filter(array_diff_key($row, array_flip($but)), filled(...)) !== []);
        $this->merge(['sources' => $rows('sources'), 'treatments' => $rows('treatments', ['is_medicine'])]);
    }

    public function rules(): array
    {
        $subject = in_array($this->input('subject'), KnowledgeEntry::SUBJECTS, true) ? (string) $this->input('subject') : 'crop';
        $number = fn (int $max) => ['nullable', 'numeric', 'decimal:0,3', 'gt:0', 'max:'.$max];

        return [
            'rev' => ['nullable', 'integer', 'min:1'],
            'subject' => ['required', ...FieldRules::oneOf(KnowledgeEntry::SUBJECTS)],
            'kind' => ['required', ...FieldRules::oneOf(KnowledgeEntry::KINDS)],
            'crop_ids' => ['nullable', 'array', 'max:30'],
            'crop_ids.*' => ['uuid', Rule::exists(Crop::class, 'id')],
            'animal_kinds' => ['nullable', 'array'],
            'animal_kinds.*' => FieldRules::oneOf(KnowledgeEntry::ANIMALS),
            'name_bn' => ['required', ...FieldRules::shortText(120)],
            'name_en' => ['required', ...FieldRules::shortText(120), 'regex:/[A-Za-z]/'],
            'local_names' => ['nullable', ...FieldRules::shortText(300)],
            'signs' => ['nullable', 'array:'.implode(',', array_merge(...array_values(KnowledgeEntry::PARTS)))],
            'signs.*' => ['nullable', ...FieldRules::longText(1000)],
            'months' => ['nullable', 'array', 'max:12'],
            'months.*' => ['integer', 'between:1,12', 'distinct'],
            'weather' => ['nullable', ...FieldRules::longText(500)],
            'looks_like' => ['nullable', ...FieldRules::longText(2000)],
            'first_steps' => ['nullable', ...FieldRules::longText(3000)],
            'prevention' => ['nullable', ...FieldRules::longText(3000)],
            'see_somebody' => ['nullable', ...FieldRules::longText(1000)],
            'change_note' => ['nullable', ...FieldRules::longText(300)],
            'sources' => ['nullable', 'array', 'max:'.KnowledgeSettings::get('sources_max')],
            'sources.*.org' => ['required', ...FieldRules::shortText(160)],
            'sources.*.title' => ['required', ...FieldRules::shortText(200)],
            'sources.*.year' => ['required', 'integer', 'between:1950,'.now('Asia/Dhaka')->year],
            'sources.*.url' => ['nullable', 'string', 'url:http,https', 'max:300'],
            'treatments' => ['nullable', 'array', 'max:'.KnowledgeSettings::get('treatments_max')],
            'treatments.*.is_medicine' => ['required', 'boolean'],
            'treatments.*.ingredient' => ['required', ...FieldRules::shortText(160)],
            'treatments.*.group_name' => ['nullable', ...FieldRules::shortText(160)],
            'treatments.*.dose_from' => $number(Reckoner::DOSE_MAX),
            'treatments.*.dose_to' => $number(Reckoner::DOSE_MAX),
            'treatments.*.dose_unit' => ['nullable', ...FieldRules::oneOf(KnowledgeTreatment::UNITS)],
            'treatments.*.dose_per' => ['nullable', ...FieldRules::oneOf(KnowledgeTreatment::PER[$subject])],
            'treatments.*.water_litre' => $subject === 'crop' ? $number(Reckoner::WATER_MAX) : ['prohibited'],
            'treatments.*.water_per' => ['nullable', ...FieldRules::oneOf(KnowledgeTreatment::AREAS)],
            'treatments.*.times_max' => ['nullable', ...FieldRules::count(1, 50)],
            'treatments.*.gap_days' => ['nullable', ...FieldRules::count(1, 365)],
            ...array_fill_keys(array_map(fn (string $f) => 'treatments.*.'.$f, array_slice(self::COUNTS, 2)), ['nullable', ...FieldRules::count(0, 730)]),
            'treatments.*.safety' => ['nullable', ...FieldRules::longText(1000)],
            'treatments.*.registered' => ['nullable', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            foreach (self::FREE as $field) {
                DoseWords::found((string) $this->input($field)) && $validator->errors()->add($field, __('farm_knowledge.errors.dose_in_words'));
            }

            foreach ((array) $this->input('signs') as $part => $text) {
                is_string($text) && DoseWords::found($text) && $validator->errors()->add('signs.'.$part, __('farm_knowledge.errors.dose_in_words'));
            }

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            foreach ((array) $this->input('treatments') as $i => $row) {
                if (filled($row['safety'] ?? null) && DoseWords::found($row['safety'])) {
                    $validator->errors()->add("treatments.$i.safety", __('farm_knowledge.errors.dose_in_words'));
                }
                if (filled($row['dose_to'] ?? null) && (blank($row['dose_from'] ?? null) || (float) $row['dose_to'] <= (float) $row['dose_from'])) {
                    $validator->errors()->add("treatments.$i.dose_to", __('farm_knowledge.errors.dose_order'));
                }
            }
        }];
    }

    /** @return array{0: array<string, mixed>, 1: list<array<string, mixed>>} the entry and its treatments */
    public function values(): array
    {
        $data = $this->validated();
        $empty = array_fill_keys(['local_names', 'looks_like', 'weather', 'first_steps', 'prevention', 'see_somebody', 'change_note'], null);
        $months = array_map(intval(...), (array) ($data['months'] ?? []));
        sort($months);
        $data['months'] = $months;
        $data['sources'] = array_values(array_map(fn (array $s) => ['org' => $s['org'], 'title' => $s['title'], 'year' => (int) $s['year'], 'url' => $s['url'] ?? null], (array) ($data['sources'] ?? [])));
        $treatments = array_values(array_map(function (array $t) {
            $t = array_map(fn ($v) => $v === '' ? null : $v, $t);
            $t['is_medicine'] = (bool) $t['is_medicine'];
            $t['registered'] = isset($t['registered']) ? (bool) $t['registered'] : null;

            return $t;
        }, (array) ($data['treatments'] ?? [])));
        unset($data['treatments'], $data['rev']);

        return [array_replace($empty, $data), $treatments];
    }

    public function attributes(): array
    {
        $names = __('farm_knowledge.fields');

        foreach (['signs' => 'signs', 'crop_ids' => 'crop_ids', 'animal_kinds' => 'animal_kinds', 'months' => 'months'] as $key => $name) {
            $names[$key.'.*'] = $names[$name];
        }
        foreach (__('farm_knowledge.treatment') as $key => $name) {
            $names['treatments.*.'.$key] = $name;
        }
        foreach (__('farm_knowledge.source') as $key => $name) {
            $names['sources.*.'.$key] = $name;
        }

        return $names;
    }
}
