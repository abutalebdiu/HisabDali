<?php

namespace App\Modules\AiDrafts\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\AiDrafts\Support\AiDraftSettings;
use App\Support\FieldRules;

/** Skip a review item, with a reason (M36.08). */
class AiReviewSkipRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['version'];
    }

    protected function mobileFields(): array
    {
        return [];
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    public function rules(): array
    {
        [$min, $max] = AiDraftSettings::range('review.skip_reason');

        return [
            'reason' => ['required', 'min:'.$min, ...FieldRules::longText($max)],
            'version' => ['required', 'integer', 'min:1'],
        ];
    }

    public function attributes(): array
    {
        return ['reason' => __('ai_review.fields.skip_reason')];
    }
}
