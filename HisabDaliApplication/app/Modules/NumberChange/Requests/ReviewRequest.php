<?php

namespace App\Modules\NumberChange\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\NumberChange\Models\AccountSecurityRequest;
use App\Support\FieldRules;

/**
 * M01.06 Admin decision on a recovery or release request (PG-D04 tab
 * "নিরাপত্তা অনুরোধ"). Added by hand: review_note required, 10 to 500
 * characters (SRS M01.06 §10), and the BR-M01.06-04 checks that passed.
 */
class ReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['review_note'];
    }

    public function rules(): array
    {
        $min = (int) config('hisabdali.number_change.review_note_min', 10);
        $max = (int) config('hisabdali.number_change.review_note_max', 500);

        return [
            'checks' => ['nullable', 'array'],
            'checks.*' => FieldRules::oneOf(AccountSecurityRequest::CHECKS),
            'review_note' => ['required', 'string', "min:{$min}", "max:{$max}"],
        ];
    }

    /** @return list<string> */
    public function checks(): array
    {
        return array_values(array_unique((array) $this->input('checks', [])));
    }

    public function attributes(): array
    {
        return __('number_recovery.fields');
    }
}
