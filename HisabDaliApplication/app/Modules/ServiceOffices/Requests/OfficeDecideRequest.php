<?php

namespace App\Modules\ServiceOffices\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ServiceOffices\Support\OfficePapers;
use App\Support\FieldRules;

/** M81.16 What an admin says of the paper of an office. Added by hand (batch 48). */
class OfficeDecideRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may do it is asked by the route or the page, and again under the lock.
        return true;
    }

    protected function textFields(): array
    {
        return ['note'];
    }

    public function rules(): array
    {
        return [
            'seen' => ['nullable', 'string', 'max:64'],
            'decision' => ['required', ...FieldRules::oneOf(['pass', 'refuse'])],
            'reason' => ['nullable', 'required_if:decision,refuse', ...FieldRules::oneOf(OfficePapers::REASONS)],
            'note' => ['nullable', 'required_if:reason,other', ...FieldRules::shortText(250)],
        ];
    }

    public function attributes(): array
    {
        return (array) __('service_offices.fields');
    }
}
