<?php

namespace App\Modules\Disputes\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Disputes\Support\DisputeSettings;
use App\Support\FieldRules;

/** M20.02 The time limits of disputes. Added by hand (batch 16). */
class DisputeSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return array_keys(DisputeSettings::RANGES);
    }

    public function rules(): array
    {
        return array_map(fn (array $range) => ['required', ...FieldRules::count(...$range)], DisputeSettings::RANGES);
    }

    /** @return array<string, int> */
    public function values(): array
    {
        return array_map(intval(...), $this->validated());
    }

    public function attributes(): array
    {
        return (array) __('dispute.settings.fields');
    }
}
