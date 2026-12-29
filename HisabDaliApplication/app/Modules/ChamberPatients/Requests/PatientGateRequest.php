<?php

namespace App\Modules\ChamberPatients\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ChamberPatients\Support\ChamberSettings;
use App\Modules\ChamberPatients\Support\PatientHouses;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M76.01 The opinion an admin writes down before chambers may keep names of patients; what may not be missing is asked again by PatientGates. Added by hand (batch 44). */
class PatientGateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['keep_months'];
    }

    protected function textFields(): array
    {
        return ['lawyer', 'words'];
    }

    public function rules(): array
    {
        return [
            // Batch 45: chamber (when nothing is said) or diagnostic.
            'house' => ['nullable', Rule::in(PatientHouses::keys())],
            'lawyer' => ['required', ...FieldRules::shortText(150), 'min:3'],
            'opinion_on' => ['required', ...FieldRules::businessDate()],
            'words' => ['required', ...FieldRules::longText(2000), 'min:10'],
            'keep_months' => ['required', ...FieldRules::count(1, (int) ChamberSettings::get('keep_months_max'))],
        ];
    }

    public function attributes(): array
    {
        return (array) __('chamber_gates.fields');
    }
}
