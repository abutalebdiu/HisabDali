<?php

namespace App\Modules\MarketPrices\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\MarketPrices\Support\PriceUnits;
use App\Support\FieldRules;

/** M29.01 The admin puts a told price right; the reason stays with it. Added by hand (batch 25). */
class PriceCorrectionRequest extends FormRequest
{
    use TakesSums;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['low', 'high'];
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    public function rules(): array
    {
        return [
            'low' => ['required', ...FieldRules::money(), 'max:10000000'],
            'high' => ['nullable', ...FieldRules::money(), 'max:10000000', 'gte:low'],
            'unit' => ['required', ...FieldRules::oneOf(array_keys(PriceUnits::UNITS))],
            'reason' => ['required', 'min:3', ...FieldRules::shortText(300)],
        ];
    }

    public function attributes(): array
    {
        return (array) __('market_prices.fields');
    }

    public function messages(): array
    {
        return ['high.gte' => __('market_prices.errors.order')];
    }
}
