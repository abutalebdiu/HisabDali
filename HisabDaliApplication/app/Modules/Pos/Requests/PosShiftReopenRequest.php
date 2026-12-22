<?php

namespace App\Modules\Pos\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Pos\Support\PosSettings;
use App\Support\FieldRules;

/**
 * The reason for reopening a closed shift (M14.05), 10–250 characters like
 * every reversal. Written by hand (batch 10).
 */
class PosShiftReopenRequest extends FormRequest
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
        [$min, $max] = PosSettings::range('shift.reason');

        return ['reason' => ['required', ...FieldRules::shortText($max), 'min:'.$min]];
    }

    public function attributes(): array
    {
        return ['reason' => __('pos_shifts.fields.reopen_reason')];
    }
}
