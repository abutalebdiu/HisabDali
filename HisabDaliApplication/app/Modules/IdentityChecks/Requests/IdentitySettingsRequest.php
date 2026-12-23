<?php

namespace App\Modules\IdentityChecks\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\IdentityChecks\Support\IdentitySettings;
use App\Support\FieldRules;

/** M80.13 The switch, the tries and how long things are kept. Added by hand (batch 22). */
class IdentitySettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return array_values(array_diff(array_keys(IdentitySettings::RANGES), ['open']));
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['open' => $this->boolean('open') ? 1 : 0]);
    }

    public function rules(): array
    {
        return array_map(fn (array $range) => ['required', ...FieldRules::count(...$range)], IdentitySettings::RANGES);
    }

    /** @return array<string, int> */
    public function values(): array
    {
        return array_map(intval(...), $this->validated());
    }

    public function attributes(): array
    {
        return (array) __('identity_checks.settings.fields');
    }
}
