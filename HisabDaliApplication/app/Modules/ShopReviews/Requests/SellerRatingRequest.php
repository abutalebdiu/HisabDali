<?php

namespace App\Modules\ShopReviews\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ShopReviews\Models\SellerRating;
use App\Support\FieldRules;

/** M20.03 The three stars for the seller. Added by hand (batch 17). */
class SellerRatingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return SellerRating::PARTS;
    }

    public function rules(): array
    {
        return array_fill_keys(SellerRating::PARTS, ['required', ...FieldRules::count(1, 5)]);
    }

    /** @return array{as_described: int, sending: int, talking: int} */
    public function stars(): array
    {
        return array_map(intval(...), $this->validated());
    }

    public function attributes(): array
    {
        return __('shop_review.parts');
    }
}
