<?php

namespace App\Modules\Properties\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Flats\Support\FlatSettings;
use App\Modules\Properties\Models\RentUnit;
use App\Support\FieldRules;

/** M55.01 Many units of a house in one go, looked over before. Added by hand (batch 33). */
class ManyUnitsRequest extends FormRequest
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
        return ['rows.*.number'];
    }

    public function rules(): array
    {
        // As many as FlatNumbers makes.
        return ['house_id' => ['required', 'uuid'], 'kind' => ['required', ...FieldRules::oneOf(RentUnit::KINDS)], 'rows' => ['required', 'array', 'max:'.FlatSettings::get('many_max')], 'rows.*' => ['array'],
            'rows.*.number' => ['nullable', ...FieldRules::shortText(20)], 'rows.*.floor' => ['nullable', ...FieldRules::count(0, 100)], 'rows.*.sq_ft' => ['nullable', ...FieldRules::count(1, 100000)]];
    }

    public function attributes(): array
    {
        $f = (array) __('rent_units.fields');

        return ['house_id' => $f['house_id'], 'kind' => $f['kind'], 'rows' => __('rent_units.title'), 'rows.*.number' => $f['number'], 'rows.*.floor' => $f['floor'], 'rows.*.sq_ft' => $f['sq_ft']];
    }

    /** @return list<array<string, mixed>> */
    public function rows(): array
    {
        $v = $this->validated();

        return array_values(array_map(fn (array $r) => ['kind' => $v['kind'], 'number' => $r['number'] ?? null, 'floor' => blank($r['floor'] ?? null) ? null : (int) $r['floor'], 'sq_ft' => blank($r['sq_ft'] ?? null) ? null : (int) $r['sq_ft']], $v['rows'] ?? []));
    }
}
