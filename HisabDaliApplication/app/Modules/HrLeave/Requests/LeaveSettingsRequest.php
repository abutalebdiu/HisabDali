<?php

namespace App\Modules\HrLeave\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M79.03 The owner's rules about leave. Added by hand (batch 19). */
class LeaveSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['self_request' => $this->boolean('self_request')]);
    }

    public function rules(): array
    {
        return ['self_request' => ['boolean'], 'over' => ['required', ...FieldRules::oneOf(['warn', 'refuse'])], 'unnamed_paid' => ['required', ...FieldRules::oneOf(['0', '1'])]];
    }

    /** @return array{self_request: int, over: string, unnamed_paid: int} */
    public function values(): array
    {
        return ['self_request' => (int) $this->validated('self_request'), 'over' => (string) $this->validated('over'), 'unnamed_paid' => (int) $this->validated('unnamed_paid')];
    }

    public function attributes(): array
    {
        return (array) __('hr_leave.settings.fields');
    }
}
