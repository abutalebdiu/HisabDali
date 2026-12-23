<?php

namespace App\Modules\MarketPrices\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M29.01 Why a price or a proposed market is not taken; the person who told it reads this. Added by hand (batch 25). */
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
        return ['reason' => ['required', 'min:3', ...FieldRules::shortText(300)]];
    }

    public function attributes(): array
    {
        return (array) __('market_prices.fields');
    }
}
