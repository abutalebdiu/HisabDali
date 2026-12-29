<?php

namespace App\Modules\VetVaccines\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\VetVaccines\Support\SmsRules;
use App\Support\FieldRules;

/** M78.03 The SMS switch of a vet clinic with its days and limits. Added by hand (batch 45). */
class VetSmsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['before', 'sms_day', 'sms_month'];
    }

    public function rules(): array
    {
        return ['sms' => ['nullable', 'boolean'], 'before' => ['required', ...FieldRules::count(1, (int) SmsRules::get('before_max'))], 'sms_day' => ['required', ...FieldRules::count(1, (int) SmsRules::get('sms_day_max'))], 'sms_month' => ['required', ...FieldRules::count(1, (int) SmsRules::get('sms_month_max'))]];
    }

    public function attributes(): array
    {
        return (array) __('vet_sms.fields');
    }
}
