<?php

namespace App\Modules\FarmKnowledge\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M27.03 The words that go with a step: who checked, why it is given back or hidden. Added by hand (batch 25). */
class KnowledgeStepRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['checker_name', 'checker_post', 'back_note', 'reason'];
    }

    public function rules(): array
    {
        return match (true) {
            $this->routeIs('*.publish', '*.recheck') => ['checker_name' => ['required', ...FieldRules::personName()], 'checker_post' => ['required', 'min:3', ...FieldRules::shortText(160)], 'sure' => ['accepted']],
            $this->routeIs('*.back') => ['back_note' => ['required', 'min:3', ...FieldRules::longText(500)]],
            default => ['reason' => ['required', 'min:3', ...FieldRules::longText(500)]],
        };
    }

    public function attributes(): array
    {
        return __('farm_knowledge.step');
    }
}
