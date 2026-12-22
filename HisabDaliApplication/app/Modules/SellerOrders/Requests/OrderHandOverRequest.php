<?php

namespace App\Modules\SellerOrders\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Support\FieldRules;

/** M15.08 Who carries the goods: the seller's own man, a courier or somebody else. Added by hand (batch 12). */
class OrderHandOverRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function mobileFields(): array
    {
        return ['carrier_mobile'];
    }

    protected function textFields(): array
    {
        return ['carrier_name', 'tracking_no'];
    }

    public function rules(): array
    {
        return [
            'carrier_kind' => ['required', ...FieldRules::oneOf(SellerOrder::TYPED_CARRIERS)],
            'carrier_name' => ['nullable', 'required_unless:carrier_kind,own', ...FieldRules::shortText(100)],
            'carrier_mobile' => ['nullable', ...FieldRules::mobile()],
            'tracking_no' => ['nullable', ...FieldRules::shortText(60)],
        ];
    }

    public function attributes(): array
    {
        return (array) __('seller_order.carrier');
    }

    public function messages(): array
    {
        return ['carrier_name.required_unless' => __('seller_order.errors.carrier_name')];
    }
}
