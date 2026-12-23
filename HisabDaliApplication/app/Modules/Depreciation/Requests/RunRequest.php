<?php

namespace App\Modules\Depreciation\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M33.05 The period on the page, with the sum it showed. Added by hand (batch 25). */
class RunRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['ends_on' => ['required', ...FieldRules::businessDate()], 'seen' => ['required', 'integer', 'min:1'], 'form_key' => ['required', 'uuid']];
    }
}
