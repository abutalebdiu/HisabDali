<?php

namespace App\Modules\FreeMoney\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M47.03 The small forms: the bank's paper of a withdrawal, or why something is taken back. Added by hand (batch 29). */
class StepRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['why', 'certificate_no', 'reference', 'note'];
    }

    public function rules(): array
    {
        return $this->isMethod('PUT')
            ? ['certificate_no' => ['nullable', ...FieldRules::shortText(80)], 'paper_on' => ['nullable', ...FieldRules::businessDate()], 'reference' => ['nullable', ...FieldRules::shortText(80)], 'note' => ['nullable', ...FieldRules::shortText(200)]]
            : ['why' => ['required', ...FieldRules::shortText(200)]];
    }

    public function attributes(): array
    {
        return collect(['why', 'certificate_no', 'paper_on', 'reference', 'note'])->mapWithKeys(fn (string $f) => [$f => __('free_money.fields.'.$f)])->all();
    }

    /** @return array<string, ?string> */
    public function papers(): array
    {
        return $this->safe()->only(['certificate_no', 'paper_on', 'reference', 'note']);
    }
}
