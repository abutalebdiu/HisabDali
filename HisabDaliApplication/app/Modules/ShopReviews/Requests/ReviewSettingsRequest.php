<?php

namespace App\Modules\ShopReviews\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ShopReviews\Support\ReviewSettings;
use App\Support\FieldRules;

/** M20.03 The limits of reviews. Added by hand (batch 17). */
class ReviewSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return array_keys(ReviewSettings::RANGES);
    }

    public function rules(): array
    {
        return array_map(fn (array $range) => ['required', ...FieldRules::count(...$range)], ReviewSettings::RANGES);
    }

    /** @return array<string, int> */
    public function values(): array
    {
        return array_map(intval(...), $this->validated());
    }

    public function attributes(): array
    {
        return __('shop_review.settings.fields');
    }
}
