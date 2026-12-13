<?php

namespace App\Modules\Cashbook\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Cashbook\Support\CashbookSettings;
use App\Support\FieldRules;

/**
 * The reason for reversing a posted cash count (FR-M13.02-13: 10–250
 * characters, MSG-M13.11-04).
 */
class ReasonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    public function rules(): array
    {
        [$min, $max] = CashbookSettings::range('reason');

        return ['reason' => ['required', ...FieldRules::shortText($max), 'min:'.$min]];
    }

    public function attributes(): array
    {
        return ['reason' => __('cash_counts.fields.reason')];
    }
}
