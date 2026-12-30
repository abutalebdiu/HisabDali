<?php

namespace App\Modules\FishCycles\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M85.02 Fish put into a cycle that runs. Added by hand (batch 47). */
class StockRequest extends FormRequest
{
    use ReadsFish;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return $this->fishNumbers();
    }

    protected function textFields(): array
    {
        return ['note', ...$this->fishWords()];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->tidyFish('done_on');
    }

    public function rules(): array
    {
        return ['form_key' => ['required', 'uuid'], 'done_on' => ['required', ...FieldRules::businessDate()], 'note' => ['nullable', ...FieldRules::shortText(200)]] + $this->fishRules();
    }

    /** @return array<string, mixed> as Cycles::stock() takes it */
    public function details(): array
    {
        return $this->fish($this->validated());
    }

    public function attributes(): array
    {
        return $this->fishNames();
    }
}
