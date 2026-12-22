<?php

namespace App\Modules\ShopOffers\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M21.01, M21.02 HisabDali stops an offer or a coupon: always with a reason the seller reads. Added by hand (batch 18). */
class StopRequest extends FormRequest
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
        return ['reason' => ['required', ...FieldRules::shortText(300), 'min:3']];
    }

    public function attributes(): array
    {
        return ['reason' => __('shop_offer.reason')];
    }
}
