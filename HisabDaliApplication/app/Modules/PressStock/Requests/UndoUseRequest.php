<?php

namespace App\Modules\PressStock\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Vouchers\Support\VoucherSettings;

/** M46.04 Why an entry of paper and ink is taken back. Added by hand (batch 29). */
class UndoUseRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked on the route (permission middleware).
        return true;
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    public function rules(): array
    {
        [$min, $max] = VoucherSettings::range('reason');

        return ['reason' => ['required', 'string', 'min:'.$min, 'max:'.min(200, $max)]];
    }

    public function messages(): array
    {
        [$min, $max] = VoucherSettings::range('reason');
        $text = __('vouchers.errors.reason', ['min' => $min, 'max' => min(200, $max)]);

        return ['reason.required' => $text, 'reason.min' => $text, 'reason.max' => $text];
    }

    public function attributes(): array
    {
        return ['reason' => __('press_stock.fields.reason')];
    }
}
