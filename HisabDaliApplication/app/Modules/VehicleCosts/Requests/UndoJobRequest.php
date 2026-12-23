<?php

namespace App\Modules\VehicleCosts\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Vouchers\Support\VoucherSettings;

/** M37.05 Why a repair is taken back; as long as the reason of a voucher has to be. Added by hand (batch 24). */
class UndoJobRequest extends FormRequest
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
        return ['reason' => __('vehicle_costs.fields.reason')];
    }
}
