<?php

namespace App\Modules\SalonCommission\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Vouchers\Support\VoucherSettings;

/** M42.04 Why a month is opened again or a payment is taken back; as long as the reason of a voucher has to be. Added by hand (batch 26). */
class CommissionReasonRequest extends FormRequest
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

        return ['reason' => ['required', 'string', 'min:'.$min, 'max:'.min($max, 250)]];
    }

    public function attributes(): array
    {
        return (array) __('salon_commission.fields');
    }
}
