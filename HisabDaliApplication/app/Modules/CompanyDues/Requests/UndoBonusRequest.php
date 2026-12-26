<?php

namespace App\Modules\CompanyDues\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Vouchers\Support\VoucherSettings;

/** M60.03 Why a commission is taken back. Added by hand (batch 36). */
class UndoBonusRequest extends FormRequest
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
        return ['reason' => __('company_dues.bonus.reason')];
    }
}
