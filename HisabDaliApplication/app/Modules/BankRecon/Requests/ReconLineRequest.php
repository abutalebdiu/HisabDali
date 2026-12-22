<?php

namespace App\Modules\BankRecon\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** M13.16 One line of the statement typed by hand. Added by hand (batch 15). */
class ReconLineRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['amount'];
    }

    protected function textFields(): array
    {
        return ['details', 'ref'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['happened_on' => trim((string) BanglaInput::digits((string) $this->input('happened_on')))]);
    }

    public function rules(): array
    {
        return [
            'happened_on' => ['required', ...FieldRules::businessDate()],
            'way' => ['required', ...FieldRules::oneOf(['in', 'out'])],
            'amount' => ['required', ...FieldRules::money()],
            'details' => ['nullable', ...FieldRules::shortText(300)],
            'ref' => ['nullable', ...FieldRules::shortText(60)],
        ];
    }

    /** @return array{date: string, details: ?string, ref: ?string, amount: int} */
    public function line(): array
    {
        $data = $this->validated();
        $paisa = Money::toPaisa((string) $data['amount']);

        return ['date' => $data['happened_on'], 'details' => ($data['details'] ?? null) ?: null, 'ref' => ($data['ref'] ?? null) ?: null, 'amount' => $data['way'] === 'out' ? -$paisa : $paisa];
    }

    public function attributes(): array
    {
        return (array) __('bank_recons.line_fields');
    }
}
