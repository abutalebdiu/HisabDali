<?php

namespace App\Modules\Lots\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Lots\Support\LotSettings;
use App\Support\FieldRules;

/**
 * Validation for M08.02 grade and moisture of a harvest lot
 * (FR-M08.02-08). Added by hand (batch 7).
 */
class LotGradeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['moisture_pct', 'version'];
    }

    public function rules(): array
    {
        [$min, $max] = LotSettings::range('moisture');

        return [
            'grade' => ['nullable', ...FieldRules::oneOf((array) LotSettings::get('grades'))],
            'moisture_pct' => ['nullable', 'numeric', 'decimal:0,1', "min:{$min}", "max:{$max}"],
            'version' => ['required', 'integer', 'min:1'],
        ];
    }

    public function attributes(): array
    {
        return [
            'grade' => __('lots.fields.grade'),
            'moisture_pct' => __('lots.fields.moisture_pct'),
        ];
    }
}
