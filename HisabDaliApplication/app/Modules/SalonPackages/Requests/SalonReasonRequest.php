<?php

namespace App\Modules\SalonPackages\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Vouchers\Support\VoucherSettings;
use App\Support\FieldRules;

/** M42.03 One press on a package or a card with a few words why; undoing needs as many as reversing a voucher does. Added by hand (batch 26). */
class SalonReasonRequest extends FormRequest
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

        return [
            'reason' => $this->routeIs('*.undo') ? ['required', 'string', 'min:'.$min, 'max:'.$max] : ['nullable', ...FieldRules::shortText(200)],
            'ends_on' => $this->routeIs('*.longer') ? ['required', 'date_format:Y-m-d', 'before:+10 years'] : ['exclude'],
        ];
    }

    public function attributes(): array
    {
        return ['reason' => __('salon_packages.reason'), 'ends_on' => __('salon_packages.ends_on')];
    }
}
