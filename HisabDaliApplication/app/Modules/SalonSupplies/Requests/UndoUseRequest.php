<?php

namespace App\Modules\SalonSupplies\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Vouchers\Support\VoucherSettings;

/** M42.05 Why a use is taken back; as long as the reason of a voucher has to be. Added by hand (batch 26). */
class UndoUseRequest extends FormRequest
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
        return ['reason' => __('salon_supplies.fields.reason')];
    }
}
