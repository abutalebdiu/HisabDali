<?php

namespace App\Modules\Vouchers\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Vouchers\Support\VoucherSettings;

/** Reason for reversing a voucher, 10 to 250 characters (FR-M13.12-13, BR-POST-03). */
class VoucherReverseRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may reverse which voucher is checked in the controller (VoucherAccess::reverseBlock).
        return true;
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    public function rules(): array
    {
        [$min, $max] = VoucherSettings::range('reason');

        return ['reason' => ['required', 'string', 'min:'.$min, 'max:'.$max]];
    }

    public function messages(): array
    {
        [$min, $max] = VoucherSettings::range('reason');
        $text = __('vouchers.errors.reason', ['min' => $min, 'max' => $max]);

        return ['reason.required' => $text, 'reason.min' => $text, 'reason.max' => $text];
    }

    public function attributes(): array
    {
        return ['reason' => __('vouchers.fields.reason')];
    }
}
