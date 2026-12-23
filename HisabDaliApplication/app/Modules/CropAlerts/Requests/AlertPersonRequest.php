<?php

namespace App\Modules\CropAlerts\Requests;

use App\Http\Requests\FormRequest;

/** M28.02 One more person for the SMS, with the tick that the person agrees. Added by hand (batch 25). */
class AlertPersonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['who' => ['required', 'string', 'regex:/^[mp]:[0-9a-f-]{36}$/'], 'agrees' => ['nullable', 'boolean']];
    }

    public function messages(): array
    {
        return ['who.required' => __('crop_alerts.errors.who'), 'who.regex' => __('crop_alerts.errors.who')];
    }
}
