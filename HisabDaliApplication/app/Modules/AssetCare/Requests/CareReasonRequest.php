<?php

namespace App\Modules\AssetCare\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\AssetCare\Support\AssetCareSettings;
use App\Modules\Vouchers\Support\VoucherSettings;

/** M33.03 Why something is undone, taken away or stopped (a word is welcome there). Added by hand (batch 21). */
class CareReasonRequest extends FormRequest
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
        // Undoing may reverse a voucher, which wants a longer reason.
        [$min, $max] = $this->routeIs('*.undo') ? VoucherSettings::range('reason') : (array) AssetCareSettings::get('reason');

        return ['reason' => [$this->routeIs('*.stop') ? 'nullable' : 'required', 'string', 'min:'.$min, 'max:'.min(200, $max)]];
    }

    public function attributes(): array
    {
        return ['reason' => __('asset_care.fields.reason')];
    }
}
