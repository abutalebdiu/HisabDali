<?php

namespace App\Modules\AdReview\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\AdReview\Models\AdRejectReason;
use App\Modules\Classifieds\Support\AdSettings;
use App\Support\Access\Access;
use App\Support\FieldRules;

/** M80.07, M80.08 Why an ad is taken down: a reason of the list, own words, or both; the poster reads it. Added by hand (batch 20, in place of the one of batch 19). */
class AdTakeDownRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['step'];
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    public function rules(): array
    {
        $least = (int) ((array) AdSettings::get('reason'))[0];

        return [
            'reason_key' => ['nullable', ...FieldRules::oneOf(array_keys(AdRejectReason::options()))],
            'reason' => ['nullable', 'required_without:reason_key', 'string', 'min:'.$least, 'max:400'],
            'step' => ['nullable', 'integer', 'between:1,4'],
        ];
    }

    public function messages(): array
    {
        return ['reason.required_without' => __('ad_review.errors.reason')];
    }

    public function attributes(): array
    {
        return ['reason_key' => __('ad_review.form.reason'), 'reason' => __('ad_review.form.words')];
    }

    public function key(): ?string
    {
        return $this->validated('reason_key') ?: null;
    }

    public function words(): ?string
    {
        return $this->validated('reason');
    }

    /** @return array{step: int|null, sure: bool, hard: bool} */
    public function ladder(): array
    {
        return ['step' => $this->validated('step') === null ? null : (int) $this->validated('step'), 'sure' => $this->boolean('sure'), 'hard' => Access::allows('admin.ad.sanction')];
    }
}
