<?php

namespace App\Modules\MarketPrices\Requests;

use App\Http\Requests\FormRequest;
use App\Models\Upazila;
use App\Modules\MarketPrices\Models\PriceMarket;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M29.01 A market somebody knows and we do not. Added by hand (batch 25). */
class MarketProposalRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may propose one is checked on the route (permission middleware).
        return true;
    }

    protected function textFields(): array
    {
        return ['name_bn'];
    }

    public function rules(): array
    {
        return [
            'name_bn' => ['required', 'min:2', ...FieldRules::shortText(100)],
            'type' => ['required', ...FieldRules::oneOf(PriceMarket::TYPES)],
            'place_district' => ['nullable', 'uuid'],
            'upazila_id' => ['required', 'uuid', Rule::exists('upazilas', 'id')->where('status', Upazila::statusActive())->whereNot('type', Upazila::THANA)],
            'days' => ['nullable', 'array'],
            'days.*' => ['string', ...FieldRules::oneOf(['0', '1', '2', '3', '4', '5', '6'])],
        ];
    }

    public function attributes(): array
    {
        return ['name_bn' => __('price_markets.singular')] + (array) __('price_markets.fields');
    }
}
