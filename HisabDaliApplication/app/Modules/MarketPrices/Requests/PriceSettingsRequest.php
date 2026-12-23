<?php

namespace App\Modules\MarketPrices\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\MarketPrices\Support\PriceSettings;
use App\Modules\MarketPrices\Support\Sources\PriceService;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/** M29.01 The rules of collecting prices. Added by hand (batch 25). */
class PriceSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return array_keys(PriceSettings::RANGES);
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        foreach (PriceSettings::SWITCHES as $key) {
            $this->merge([$key => $this->boolean($key)]);
        }
    }

    public function rules(): array
    {
        return array_map(fn (array $range) => ['required', ...FieldRules::count(...$range)], PriceSettings::RANGES) + array_fill_keys(PriceSettings::SWITCHES, ['required', 'boolean']);
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->boolean('service_on') && PriceService::source() === null) {
                $validator->errors()->add('service_on', __('market_prices.errors.no_service'));
            }

            if (! $validator->errors()->has('window_days') && ! $validator->errors()->has('lookback_days') && (int) $this->input('window_days') > (int) $this->input('lookback_days')) {
                $validator->errors()->add('window_days', __('market_prices.errors.window'));
            }
        }];
    }

    public function attributes(): array
    {
        return (array) __('market_prices.settings');
    }
}
