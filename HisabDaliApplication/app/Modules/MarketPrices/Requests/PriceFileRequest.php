<?php

namespace App\Modules\MarketPrices\Requests;

use App\Http\Requests\FormRequest;

/** M29.01 A file of prices. Its rows are looked at in Support\PriceFiles. Added by hand (batch 25). */
class PriceFileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'max:2048', 'extensions:csv,txt,xlsx'],
            'form_key' => ['required', 'uuid'],
        ];
    }

    public function attributes(): array
    {
        return (array) __('market_prices.fields');
    }
}
