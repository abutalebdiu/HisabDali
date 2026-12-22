<?php

namespace App\Modules\AdReview\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\AdReview\Models\AdRejectReason;
use App\Support\Access\Access;
use App\Support\FieldRules;

/**
 * M80.07 Send an ad back (fields fix_*) or refuse it, with a reason of the
 * list and own words. Two forms stand on one page, so their fields have
 * names of their own. Added by hand (batch 20).
 */
class AdRefuseRequest extends FormRequest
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
        return ['words', 'fix_words'];
    }

    public function rules(): array
    {
        return [
            $this->field('reason_key') => ['required', ...FieldRules::oneOf(array_keys(AdRejectReason::options($this->isFix() ? AdRejectReason::FIX : null)))],
            $this->field('words') => ['nullable', 'string', 'max:400'],
            'step' => ['nullable', 'integer', 'between:1,4'],
        ];
    }

    public function attributes(): array
    {
        return [$this->field('reason_key') => __('ad_review.form.reason'), $this->field('words') => __('ad_review.form.words')];
    }

    /** The name of the field in this form. */
    public function field(string $name): string
    {
        return ($this->isFix() && in_array($name, ['reason_key', 'words'], true) ? 'fix_' : '').$name;
    }

    public function key(): string
    {
        return (string) $this->validated($this->field('reason_key'));
    }

    public function words(): ?string
    {
        return $this->validated($this->field('words'));
    }

    /** @return array{step: int|null, sure: bool, hard: bool} */
    public function ladder(): array
    {
        return ['step' => $this->validated('step') === null ? null : (int) $this->validated('step'), 'sure' => $this->boolean('sure'), 'hard' => Access::allows('admin.ad.sanction')];
    }

    private function isFix(): bool
    {
        return $this->routeIs('admin.ads.send_back');
    }
}
