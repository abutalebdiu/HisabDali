<?php

namespace App\Modules\AiQuestions\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\AiQuestions\Models\AiQuestion;
use App\Modules\AiQuestions\Support\AiQuestionSettings;
use App\Support\FieldRules;

/** M36.04 Was the answer what they asked for. Added by hand (batch 16). */
class AiQuestionRatingRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Only one's own question: AiQuestionController::own().
        return true;
    }

    protected function textFields(): array
    {
        return ['note'];
    }

    public function rules(): array
    {
        return [
            'rating' => ['required', ...FieldRules::oneOf([AiQuestion::GOOD, AiQuestion::BAD])],
            'note' => ['nullable', ...FieldRules::longText((int) AiQuestionSettings::get('note_max'))],
        ];
    }

    public function attributes(): array
    {
        return ['rating' => __('ai_questions.fields.rating'), 'note' => __('ai_questions.fields.note')];
    }
}
