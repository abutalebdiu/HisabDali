<?php

namespace App\Modules\Funds\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Funds\Support\Funds;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;

/** M48.05 Money from one fund to another; an empty fund is the general one. Added by hand (batch 30). */
class FundMoveRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['amount', 'day'];
    }

    protected function textFields(): array
    {
        return ['why'];
    }

    public function rules(): array
    {
        return [
            'form_key' => ['required', 'uuid'], 'from_fund' => ['nullable', 'uuid'], 'to_fund' => ['nullable', 'uuid'],
            'amount' => ['required', ...FieldRules::money()], 'day' => ['required', ...FieldRules::businessDate()], 'why' => ['required', ...FieldRules::shortText(200), 'min:3'],
        ];
    }

    public function attributes(): array
    {
        return Funds::fields();
    }

    public function paisa(): int
    {
        return Money::toPaisa((string) $this->validated('amount'));
    }

    public function fund(string $field): ?string
    {
        return $this->validated($field) ?: null;
    }
}
