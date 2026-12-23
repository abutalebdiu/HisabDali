<?php

namespace App\Modules\Rentals\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Vouchers\Support\VoucherSettings;

/** M39.03 Taking money or a bill of a rental back, with a reason. Added by hand (batch 24). */
class ReverseRequest extends FormRequest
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
        return ['reason' => __('rentals.boxes.reason')];
    }

    protected function getRedirectUrl(): string
    {
        return route('panel.rentals.show', $this->route('rental')).'#vouchers';
    }
}
