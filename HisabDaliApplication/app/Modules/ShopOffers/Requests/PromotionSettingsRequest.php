<?php

namespace App\Modules\ShopOffers\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ShopOffers\Support\PromotionSettings;
use App\Support\FieldRules;

/** M21 The rules of offers and coupons. Added by hand (batch 18). */
class PromotionSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return array_keys(PromotionSettings::RANGES);
    }

    public function rules(): array
    {
        return array_map(fn (array $range) => ['required', ...FieldRules::count(...$range)], PromotionSettings::RANGES) + array_fill_keys(PromotionSettings::SWITCHES, ['nullable', 'boolean']);
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        $switches = array_combine(PromotionSettings::SWITCHES, array_map($this->boolean(...), PromotionSettings::SWITCHES));

        return array_map(intval(...), $this->safe()->only(array_keys(PromotionSettings::RANGES))) + $switches;
    }

    public function attributes(): array
    {
        return __('shop_offer.settings.fields');
    }
}
