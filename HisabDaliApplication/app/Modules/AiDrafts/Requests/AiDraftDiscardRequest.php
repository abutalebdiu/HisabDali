<?php

namespace App\Modules\AiDrafts\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\AiDrafts\Support\AiDraftSettings;
use App\Support\FieldRules;

/** "বাতিল" with an optional reason chip (FR-M36.02-22, BR-M36.08-02). */
class AiDraftDiscardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return [];
    }

    protected function mobileFields(): array
    {
        return [];
    }

    protected function textFields(): array
    {
        return [];
    }

    public function rules(): array
    {
        return [
            'reason' => ['nullable', ...FieldRules::oneOf(AiDraftSettings::list('user_reasons'))],
        ];
    }

    public function attributes(): array
    {
        return ['reason' => __('ai_drafts.fields.discard_reason')];
    }
}
