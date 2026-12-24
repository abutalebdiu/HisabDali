<?php

namespace App\Modules\ClubGifts\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M51.02 The registration of a club at the NGO Affairs Bureau and its bank account for such money. Added by hand (batch 31). */
class ForeignPaperRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['number'];
    }

    public function rules(): array
    {
        return [
            'number' => ['required', ...FieldRules::shortText(80)],
            'registered_on' => ['required', ...FieldRules::businessDate()],
            'valid_until' => ['required', ...FieldRules::planDate(), 'after:registered_on'],
            'account_id' => ['required', 'uuid'],
        ];
    }

    public function attributes(): array
    {
        return ['number' => __('club_foreign.fields.reg_number')] + (array) __('club_foreign.fields');
    }
}
