<?php

namespace App\Modules\BigListings\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\BigListings\Support\BigSettings;
use App\Support\FieldRules;

/** M15.14 The rules of vehicles and big machines. Added by hand (batch 17). */
class BigSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return array_keys(BigSettings::RANGES);
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        foreach (BigSettings::SWITCHES as $key) {
            $this->merge([$key => $this->boolean($key)]);
        }
    }

    public function rules(): array
    {
        return array_map(fn (array $range) => ['required', ...FieldRules::count(...$range)], BigSettings::RANGES) + array_fill_keys(BigSettings::SWITCHES, ['required', 'boolean']);
    }

    /** @return array<string, int> */
    public function values(): array
    {
        return array_map(intval(...), $this->validated());
    }

    public function attributes(): array
    {
        return __('big_listings.settings.fields');
    }
}
