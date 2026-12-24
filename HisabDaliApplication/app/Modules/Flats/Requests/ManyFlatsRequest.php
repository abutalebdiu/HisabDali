<?php

namespace App\Modules\Flats\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Flats\Support\FlatSettings;
use App\Support\FieldRules;

/** M50.01 Many flats in one go, looked over before. Added by hand (batch 31). */
class ManyFlatsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['rows.*.floor', 'rows.*.sq_ft'];
    }

    protected function textFields(): array
    {
        return ['block', 'rows.*.number'];
    }

    public function rules(): array
    {
        return ['block' => ['nullable', ...FieldRules::shortText(40)], 'rows' => ['required', 'array', 'max:'.FlatSettings::get('many_max')], 'rows.*' => ['array'],
            'rows.*.number' => ['nullable', ...FieldRules::shortText(20)], 'rows.*.floor' => ['nullable', ...FieldRules::count(0, 100)], 'rows.*.sq_ft' => ['nullable', ...FieldRules::count(1, 100000)]];
    }

    public function attributes(): array
    {
        $f = (array) __('flats.fields');

        return ['block' => $f['block'], 'rows' => $f['rows'], 'rows.*.number' => $f['number'], 'rows.*.floor' => $f['floor'], 'rows.*.sq_ft' => $f['sq_ft']];
    }

    /** @return list<array<string, mixed>> */
    public function rows(): array
    {
        $v = $this->validated();

        return array_values(array_map(fn (array $r) => ['block' => $v['block'] ?? null, 'number' => $r['number'] ?? null, 'floor' => blank($r['floor'] ?? null) ? null : (int) $r['floor'], 'sq_ft' => blank($r['sq_ft'] ?? null) ? null : (int) $r['sq_ft']], $v['rows']));
    }
}
