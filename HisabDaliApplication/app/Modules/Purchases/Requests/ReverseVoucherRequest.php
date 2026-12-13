<?php

namespace App\Modules\Purchases\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Purchases\Support\PurchaseSettings;

/** Reason to reverse a purchase, a return or a supplier payment: 10–250 characters (BR-POST-03). */
class ReverseVoucherRequest extends FormRequest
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
        [$min, $max] = PurchaseSettings::range('reverse_reason');

        return ['reason' => ['required', 'string', "min:{$min}", "max:{$max}"]];
    }

    public function attributes(): array
    {
        return ['reason' => __('purchases.fields.reason')];
    }
}
