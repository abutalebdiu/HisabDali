<?php

namespace App\Modules\PriceOffers\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\PriceOffers\Support\PriceOfferSettings;
use App\Support\FieldRules;

/** M16.05 The rules of bargaining. Added by hand (batch 17). */
class PriceOfferSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return array_keys(PriceOfferSettings::RANGES);
    }

    public function rules(): array
    {
        return array_map(fn (array $range) => ['required', ...FieldRules::count(...$range)], PriceOfferSettings::RANGES) + ['enabled' => ['nullable', 'boolean']];
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        return array_map(intval(...), $this->safe()->only(array_keys(PriceOfferSettings::RANGES))) + ['enabled' => $this->boolean('enabled')];
    }

    public function attributes(): array
    {
        return __('price_offer.settings.fields');
    }
}
