<?php

namespace App\Modules\Sms\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Sms\Models\SmsMessage;
use App\Support\FieldRules;

/**
 * The owner sets a sent SMS's delivery status by hand (M22.06, BR-M22.06-02):
 * delivered, or failed with a short reason (3 to 200 characters). Written
 * by hand (the generator makes no status form).
 */
class SmsStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['error'];
    }

    public function rules(): array
    {
        return [
            'status' => ['required', ...FieldRules::oneOf([SmsMessage::DELIVERED, SmsMessage::FAILED])],
            'error' => ['nullable', 'required_if:status,'.SmsMessage::FAILED, ...FieldRules::shortText(200), 'min:3'],
        ];
    }

    public function attributes(): array
    {
        return [
            'status' => __('sms.fields.status'),
            'error' => __('sms.manual.error'),
        ];
    }
}
