<?php

namespace App\Modules\SackAdvances\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\SackAdvances\Models\SackAdvancePermit;
use App\Support\FieldRules;

/** M61.04 The paper an admin writes down before advances are opened; what may not be missing is asked again by AdvancePermits. Added by hand (batch 37). */
class PermitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['lender_name', 'given_by', 'number', 'checked_by', 'words'];
    }

    public function rules(): array
    {
        $platform = $this->route('business') === null;

        return [
            'kind' => $platform ? ['prohibited'] : ['required', ...FieldRules::oneOf(SackAdvancePermit::KINDS)],
            'lender_name' => $platform ? ['prohibited'] : ['required', ...FieldRules::shortText(100), 'min:2'],
            'given_by' => ['required', ...FieldRules::shortText(150), 'min:3'],
            'number' => ['required', ...FieldRules::shortText(80)],
            'issued_on' => ['required', ...FieldRules::businessDate()],
            'valid_until' => ['nullable', ...FieldRules::planDate(), 'after_or_equal:issued_on'],
            'no_end' => ['nullable', 'boolean'],
            'checked_by' => ['required', ...FieldRules::shortText(120), 'min:3'],
            'words' => ['required', ...FieldRules::longText(2000), 'min:10'],
        ];
    }

    public function attributes(): array
    {
        return collect((array) __('sack_advance_permits.fields'))->all();
    }
}
