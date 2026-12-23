<?php

namespace App\Modules\FuelLogs\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Vouchers\Support\VoucherSettings;

/** M40.02 Why a fill is taken back; as long as the reason of a voucher has to be. Added by hand (batch 25). */
class UndoFillRequest extends FormRequest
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
        // A reading keeps 200 letters of it.
        return ['reason' => ['required', 'string', 'min:'.VoucherSettings::range('reason')[0], 'max:200']];
    }

    public function attributes(): array
    {
        return ['reason' => __('fuel_logs.fields.reason')];
    }
}
