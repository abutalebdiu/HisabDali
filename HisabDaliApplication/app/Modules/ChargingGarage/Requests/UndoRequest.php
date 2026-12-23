<?php

namespace App\Modules\ChargingGarage\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Vouchers\Support\VoucherSettings;

/** M40.04 Taking a night or a bill back, with the reason. Added by hand (batch 26). */
class UndoRequest extends FormRequest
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

        return ['reason' => ['required', 'string', 'min:'.$min, 'max:'.$max]];
    }

    public function attributes(): array
    {
        return ['reason' => __('charging.fields.why')];
    }
}
