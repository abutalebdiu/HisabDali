<?php

namespace App\Modules\PriceOffers\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\PriceOffers\Support\PriceOfferSettings;

/** M16.05 The seller's no, with words the buyer reads. Added by hand (batch 17). */
class PriceRefuseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['why'];
    }

    public function rules(): array
    {
        [$min, $max] = (array) PriceOfferSettings::get('note');

        return ['why' => ['required', 'string', 'min:'.$min, 'max:'.$max]];
    }

    public function attributes(): array
    {
        return ['why' => __('price_offer.fields.why')];
    }
}
