<?php

namespace App\Modules\TailorMeasures\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M62.02 One measuring as the page sends it; Figures reads the boxes. Added by hand (batch 37). */
class TailorMeasureRequest extends FormRequest
{
    use SealsFigures;

    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['for_whom', 'sit'];
    }

    public function rules(): array
    {
        return [
            'garment_id' => ['required', 'uuid'],
            'for_whom' => ['nullable', ...FieldRules::shortText(60)],
            'measured_on' => ['nullable', 'date_format:Y-m-d'],
            'figures' => ['nullable', 'array', 'max:40'],
            'figures.*' => ['nullable', 'string', 'max:12'],
            'sit' => ['nullable', ...FieldRules::shortText(100)],
        ];
    }

    public function attributes(): array
    {
        return (array) __('tailor_measures.fields') + ['figures.*' => __('tailor_measures.fields.figures')];
    }
}
