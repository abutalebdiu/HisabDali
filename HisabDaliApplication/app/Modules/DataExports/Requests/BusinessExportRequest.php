<?php

namespace App\Modules\DataExports\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/**
 * M26.07 The Owner's business export form (§2 fields). Written by hand.
 * The verification code may be typed in Bangla digits ("৪৮২৯১৫", §9 mixed
 * digits); it is checked and used up by AccountSecurity\Support\Otp in the
 * controller, only after the open-export and daily-limit checks.
 */
class BusinessExportRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Owner check in the controller (MSG-M26.07-14).
        return true;
    }

    protected function numericFields(): array
    {
        return ['verification_token'];
    }

    protected function mobileFields(): array
    {
        return [];
    }

    protected function textFields(): array
    {
        return [];
    }

    public function rules(): array
    {
        return [
            'format' => ['required', ...FieldRules::oneOf(['xlsx', 'full'])],
            'include_attachments' => ['nullable', 'boolean'],
            'language' => ['required', ...FieldRules::oneOf(['bn', 'en'])],
            'verification_token' => ['required', 'string', 'max:10'],
        ];
    }

    public function after(): array
    {
        return [function ($validator) {
            if ($this->boolean('include_attachments') && $this->input('format') !== 'full') {
                $validator->errors()->add('include_attachments', __('data_exports.msg.attachments_need_full'));
            }
        }];
    }

    public function attributes(): array
    {
        return [
            'format' => __('data_exports.fields.format'),
            'include_attachments' => __('data_exports.fields.include_attachments'),
            'language' => __('data_exports.fields.language'),
            'verification_token' => __('data_exports.fields.verification_token'),
        ];
    }
}
