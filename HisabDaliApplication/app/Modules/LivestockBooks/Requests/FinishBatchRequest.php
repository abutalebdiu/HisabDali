<?php

namespace App\Modules\LivestockBooks\Requests;

use App\Http\Requests\FormRequest;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** M30.02 The last day of a batch or cycle, and what became of those still in the count. Added by hand (batch 25). */
class FinishBatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['left_reason'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['on' => is_string($this->input('on')) ? trim((string) BanglaInput::digits($this->input('on'))) : $this->input('on')]);
    }

    public function rules(): array
    {
        return ['on' => ['required', ...FieldRules::businessDate()], 'left_reason' => ['nullable', 'min:3', ...FieldRules::shortText(200)]];
    }

    public function attributes(): array
    {
        return ['on' => __('livestock_books.finish.day'), 'left_reason' => __('livestock_books.finish.explain')];
    }
}
