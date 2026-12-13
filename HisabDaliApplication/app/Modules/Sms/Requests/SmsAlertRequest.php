<?php

namespace App\Modules\Sms\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Sms\Support\SmsSettings;
use App\Support\FieldRules;

/**
 * M22.07 "কত SMS বাকি থাকলে জানাবে" (sms.low_balance_alert): a whole number
 * 0 to 100,000, 0 = no alert. Bangla digits accepted. Written by hand.
 */
class SmsAlertRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['low_balance_alert'];
    }

    public function rules(): array
    {
        return [
            'low_balance_alert' => ['required', ...FieldRules::count(0, (int) SmsSettings::get('low_balance_alert_max'))],
        ];
    }

    public function attributes(): array
    {
        return ['low_balance_alert' => __('sms.balance.low_limit')];
    }
}
