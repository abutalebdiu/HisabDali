<?php

namespace App\Modules\FarmKnowledge\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\FarmKnowledge\Support\KnowledgeSettings;
use App\Support\FieldRules;

/** M27.03 The rules of the store. Added by hand (batch 25). */
class KnowledgeSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return array_keys(KnowledgeSettings::RANGES);
    }

    public function rules(): array
    {
        return array_map(fn (array $range) => ['required', ...FieldRules::count(...$range)], KnowledgeSettings::RANGES);
    }

    /** @return array<string, int> */
    public function values(): array
    {
        return array_map(intval(...), $this->validated());
    }

    public function attributes(): array
    {
        return __('farm_knowledge.settings.fields');
    }
}
