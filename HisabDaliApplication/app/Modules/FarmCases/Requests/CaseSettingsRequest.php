<?php

namespace App\Modules\FarmCases\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\FarmCases\Support\Cases;
use App\Modules\FarmCases\Support\CaseSettings;
use App\Support\FieldRules;

/** M27.01, M27.04 The rules of questions to an expert and pictures of crops. Added by hand (batch 25). */
class CaseSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return array_keys(CaseSettings::RANGES);
    }

    public function rules(): array
    {
        return array_map(fn (array $range) => ['required', ...FieldRules::count(...$range)], CaseSettings::RANGES)
            + ['open' => ['nullable', 'boolean', fn (string $a, mixed $v, \Closure $fail) => $v && ! Cases::hasExpert() ? $fail(__('farm_cases.errors.no_agronomist')) : null]];
    }

    /** @return array<string, int> */
    public function values(): array
    {
        return array_map(intval(...), $this->safe()->only(array_keys(CaseSettings::RANGES))) + ['open' => $this->boolean('open') ? 1 : 0];
    }

    public function attributes(): array
    {
        return __('farm_cases.settings.fields');
    }
}
