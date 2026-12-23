<?php

namespace App\Modules\StaffFunds\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\StaffFunds\Support\FundSettings;
use App\Support\FieldRules;

/** M79.10 Taking something back, with why. Added by hand (batch 26). */
class UndoRequest extends FormRequest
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
        [$min, $max] = (array) FundSettings::get('undo_reason');

        return ['reason' => ['required', 'min:'.$min, ...FieldRules::shortText($max)]];
    }

    public function attributes(): array
    {
        return ['reason' => __('staff_funds.fields.reason')];
    }
}
