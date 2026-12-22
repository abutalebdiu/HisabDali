<?php

namespace App\Modules\Featured\Requests;

use App\Modules\BigListings\Requests\BigFeeRequest;
use App\Modules\Featured\Models\FeaturedListing;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** M21.03 What the seller chose and how the money was sent. The rules of the payment are those of the listing fee of vehicles (BigFeeRequest). Added by hand (batch 18). */
class FeaturedAskRequest extends BigFeeRequest
{
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        foreach (['days', 'seen_paisa', 'from'] as $key) {
            $this->merge([$key => BanglaInput::digits($this->input($key))]);
        }
    }

    public function rules(): array
    {
        return self::choice() + ['seen_paisa' => ['required', 'integer', 'min:1']] + parent::rules();
    }

    /** What the first step reads from the address too. @return array<string, list<mixed>> */
    public static function choice(): array
    {
        return [
            'listing' => ['required', 'uuid'],
            'place' => ['required', ...FieldRules::oneOf(FeaturedListing::PLACES)],
            'from' => ['required', ...FieldRules::planDate()],
            'days' => ['required', ...FieldRules::count(1, 365)],
        ];
    }

    public function attributes(): array
    {
        return parent::attributes() + __('featured.fields');
    }
}
