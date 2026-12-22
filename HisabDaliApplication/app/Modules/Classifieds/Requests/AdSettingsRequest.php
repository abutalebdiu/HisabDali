<?php

namespace App\Modules\Classifieds\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Classifieds\Support\AdSettings;
use App\Support\FieldRules;

/** M80.02 The rules and limits of personal ads. Added by hand (batch 19). */
class AdSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return array_keys(AdSettings::RANGES);
    }

    protected function textFields(): array
    {
        return AdSettings::WORDS;
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        foreach (AdSettings::SWITCHES as $key) {
            $this->merge([$key => $this->boolean($key)]);
        }
    }

    public function rules(): array
    {
        return array_map(fn (array $range) => ['required', ...FieldRules::count(...$range)], AdSettings::RANGES)
            + array_fill_keys(AdSettings::SWITCHES, ['required', 'boolean']) + array_fill_keys(AdSettings::WORDS, ['nullable', 'string', 'max:5000']);
    }

    /** @return array<string, int|string> */
    public function values(): array
    {
        $words = array_flip(AdSettings::WORDS);

        return array_map(intval(...), array_diff_key($this->validated(), $words)) + array_map(strval(...), array_intersect_key($this->validated(), $words));
    }

    public function attributes(): array
    {
        return __('classifieds.settings.fields');
    }
}
