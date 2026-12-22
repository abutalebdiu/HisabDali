<?php

namespace App\Modules\AdReview\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\AdReview\Support\AdSanctions;
use App\Modules\Classifieds\Models\AdSanction;
use App\Support\FieldRules;
use Carbon\CarbonInterface;

/** M80.08 Hide the ads of a person or shut them out, for so many days or until it is lifted. Shutting out needs a second tick. Added by hand (batch 20). */
class AdPersonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['days'];
    }

    protected function textFields(): array
    {
        return ['why'];
    }

    public function rules(): array
    {
        return [
            'kind' => ['required', ...FieldRules::oneOf(AdSanctions::BY_HAND)],
            'days' => ['nullable', 'integer', 'between:1,3650'],
            'why' => ['required', 'string', 'min:5', 'max:400'],
            'certain' => $this->input('kind') === AdSanction::BANNED ? ['accepted'] : ['nullable'],
        ];
    }

    public function messages(): array
    {
        return ['certain.accepted' => __('ad_review.errors.certain')];
    }

    public function attributes(): array
    {
        return ['kind' => __('ad_review.person.kind'), 'days' => __('ad_review.person.days'), 'why' => __('ad_review.person.why')];
    }

    public function until(): ?CarbonInterface
    {
        return $this->validated('days') === null ? null : now()->addDays((int) $this->validated('days'));
    }
}
