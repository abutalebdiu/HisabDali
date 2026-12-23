<?php

namespace App\Modules\FreeProjects\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\FreeProjects\Models\FreeProject;
use App\Modules\FreeProjects\Support\FreeSettings;
use App\Modules\FreeProjects\Support\Fx;
use App\Support\FieldRules;

/** M47.01 A project; an empty price means it is not agreed yet. Added by hand (batch 29). */
class FreeProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['price', 'cap'];
    }

    protected function mobileFields(): array
    {
        return ['client_mobile'];
    }

    protected function textFields(): array
    {
        return ['name', 'client_name', 'country', 'source_words', 'notes'];
    }

    public function rules(): array
    {
        $day = ['date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'];

        return [
            'form_key' => ['nullable', 'uuid'],
            'name' => ['required', 'min:2', ...FieldRules::shortText(120)],
            'party_id' => ['nullable', 'uuid'],
            'client_name' => ['nullable', 'required_without:party_id', 'min:2', ...FieldRules::shortText(100)],
            'client_mobile' => ['nullable', ...FieldRules::mobile()],
            'same_person' => ['nullable', 'boolean'],
            'email' => ['nullable', 'email', 'max:150'],
            'country' => ['nullable', ...FieldRules::shortText(60)],
            'kind' => ['required', ...FieldRules::oneOf(FreeProject::KINDS)],
            'currency' => ['required', ...FieldRules::oneOf(array_keys(Fx::currencies()))],
            'price' => ['nullable', ...FieldRules::money(), 'max:999999999'],
            'cap' => ['nullable', ...FieldRules::count(1, 20000)],
            'source' => ['required', ...FieldRules::oneOf((array) FreeSettings::get('sources'))],
            'source_words' => ['nullable', 'required_if:source,other', ...FieldRules::shortText(60)],
            'starts_on' => ['required', ...$day],
            'ends_on' => ['nullable', ...$day, 'after_or_equal:starts_on'],
            'started' => ['nullable', 'boolean'],
            'members' => ['nullable', 'array', 'max:'.FreeSettings::get('people_max')], 'members.*' => ['uuid'],
            'people' => ['nullable', 'array', 'max:'.FreeSettings::get('people_max')], 'people.*' => ['uuid'],
            'notes' => ['nullable', ...FieldRules::shortText(1000)],
        ];
    }

    /** As Projects::create() and update() take it. @return array<string, mixed> */
    public function details(): array
    {
        $data = $this->validated();
        $price = Fx::minor($data['price'] ?? null);
        $hourly = $data['kind'] === FreeProject::HOURLY;

        return ['price_minor' => $hourly ? null : $price, 'hour_minor' => $hourly ? $price : null, 'cap_minutes' => filled($data['cap'] ?? null) ? (int) $data['cap'] * 60 : null,
            'started' => (bool) ($data['started'] ?? false), 'same_person' => (bool) ($data['same_person'] ?? false), 'members' => (array) ($data['members'] ?? []), 'people' => (array) ($data['people'] ?? [])] + $data;
    }

    public function attributes(): array
    {
        return (array) __('free_projects.fields');
    }
}
