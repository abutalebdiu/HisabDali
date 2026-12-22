<?php

namespace App\Modules\Delivery\Requests;

use App\Http\Requests\FormRequest;

/** M19.03 The day the buyer comes; whether the shop hands out goods that day is asked under the order's lock (PickupPlans). Added by hand (batch 14). */
class PickupDayRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['comes_on'];
    }

    public function rules(): array
    {
        return ['comes_on' => ['required', 'date_format:Y-m-d']];
    }

    public function attributes(): array
    {
        return ['comes_on' => __('delivery.pickup.day')];
    }
}
