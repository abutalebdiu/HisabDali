<?php

namespace App\Modules\ClubGifts\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M51.02 The legal opinion an admin writes down before money from abroad is opened; what may not be missing is asked again by ForeignChecks. Added by hand (batch 31). */
class ForeignCheckRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['given_by', 'number', 'words'];
    }

    public function rules(): array
    {
        return [
            'given_by' => ['required', ...FieldRules::shortText(150), 'min:3'],
            'number' => ['required', ...FieldRules::shortText(80)],
            'issued_on' => ['required', ...FieldRules::businessDate()],
            'words' => ['required', ...FieldRules::longText(2000), 'min:10'],
        ];
    }

    public function attributes(): array
    {
        return (array) __('club_foreign.fields');
    }
}
