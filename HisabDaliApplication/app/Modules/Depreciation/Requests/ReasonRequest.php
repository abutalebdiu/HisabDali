<?php

namespace App\Modules\Depreciation\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Vouchers\Support\VoucherSettings;

/** M33.05 Why something is taken back. Added by hand (batch 25). */
class ReasonRequest extends FormRequest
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

    public function reason(): string
    {
        return (string) $this->validated('reason');
    }

    public function attributes(): array
    {
        return (array) __('depreciation.fields');
    }
}
