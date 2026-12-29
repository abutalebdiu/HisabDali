<?php

namespace App\Modules\ChamberSerials\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ChamberPatients\Support\ChamberSettings;
use App\Support\FieldRules;

/** M76.01 The switches of the SMS and the screen of the waiting room. Added by hand (batch 44). */
class ChamberSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // permission on the route
    }

    protected function numericFields(): array
    {
        return ['near', 'screen_seconds'];
    }

    protected function textFields(): array
    {
        return ['sms_name'];
    }

    public function rules(): array
    {
        return [
            'sms_name' => ['nullable', ...FieldRules::shortText((int) ChamberSettings::get('sms_name_max'))],
            'sms_given' => ['nullable', 'boolean'], 'sms_near' => ['nullable', 'boolean'], 'sms_before' => ['nullable', 'boolean'],
            'near' => ['required', ...FieldRules::count((int) ChamberSettings::get('near_min'), (int) ChamberSettings::get('near_max'))],
            'screen_seconds' => ['required', ...FieldRules::count((int) ChamberSettings::get('screen_min'), (int) ChamberSettings::get('screen_max'))],
        ];
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        return ['sms_name' => blank($this->validated('sms_name')) ? null : (string) $this->validated('sms_name'), 'sms_given' => $this->boolean('sms_given'), 'sms_near' => $this->boolean('sms_near'), 'sms_before' => $this->boolean('sms_before'), 'near' => (int) $this->validated('near'), 'screen_seconds' => (int) $this->validated('screen_seconds')];
    }

    public function attributes(): array
    {
        return array_map(strval(...), (array) __('chamber_hours.fields'));
    }
}
