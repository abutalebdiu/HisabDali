<?php

namespace App\Modules\SetOffs\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Vouchers\Support\VoucherSettings;

/** M57.06 Why a setting off is taken back. Added by hand (batch 35). */
class UndoSetOffRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    public function rules(): array
    {
        [$min, $max] = VoucherSettings::range('reason');

        return ['reason' => ['required', 'string', 'min:'.$min, 'max:'.min($max, 200)]];
    }

    public function attributes(): array
    {
        return ['reason' => __('set_offs.fields.reason')];
    }
}
