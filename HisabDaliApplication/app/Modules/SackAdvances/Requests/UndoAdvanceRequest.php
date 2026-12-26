<?php

namespace App\Modules\SackAdvances\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Vouchers\Support\VoucherSettings;

/** M61.04 Why an advance or one of its steps is taken back; as long as for a voucher. Added by hand (batch 37). */
class UndoAdvanceRequest extends FormRequest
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

        return ['reason' => ['required', 'string', 'min:'.$min, 'max:'.min(250, $max)]];
    }

    public function attributes(): array
    {
        return ['reason' => __('sack_advances.fields.reason')];
    }
}
