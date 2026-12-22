<?php

namespace App\Modules\AiQuestions\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\AiQuestions\Support\AiQuestionSettings;
use App\Support\FieldRules;

/** M36.04 The words of a question. Digits stay as typed; the server reads them. Added by hand (batch 16). */
class AiQuestionRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may ask is checked on the route.
        return true;
    }

    protected function textFields(): array
    {
        return ['text'];
    }

    public function rules(): array
    {
        return [
            'text' => ['required', ...FieldRules::longText((int) AiQuestionSettings::get('max_chars'))],
            'client_request_id' => ['nullable', 'uuid'],
        ];
    }

    public function attributes(): array
    {
        return ['text' => __('ai_questions.fields.text')];
    }
}
