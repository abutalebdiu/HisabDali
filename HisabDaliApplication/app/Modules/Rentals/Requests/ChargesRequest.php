<?php

namespace App\Modules\Rentals\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\Rentals\Models\RentalCharge;
use App\Support\FieldRules;

/** M39.03 What is added to the rent by hand, or taken off; a row without a sum is left out. Added by hand (batch 24). */
class ChargesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['rows.*.amount'];
    }

    protected function textFields(): array
    {
        return ['rows.*.label'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['rows' => array_values(array_filter((array) $this->input('rows'), fn ($row) => is_array($row) && filled($row['amount'] ?? null)))]);
    }

    public function rules(): array
    {
        return ['rows' => ['array', 'max:20'], 'rows.*.kind' => ['required', ...FieldRules::oneOf(RentalCharge::KINDS)], 'rows.*.label' => ['nullable', ...FieldRules::shortText(120)], 'rows.*.amount' => ['required', ...FieldRules::moneyOrZero()]];
    }

    /** @return list<array{kind: string, label: ?string, amount_paisa: int}> */
    public function lines(): array
    {
        return array_values(array_filter(array_map(fn (array $row) => ['kind' => $row['kind'], 'label' => $row['label'] ?? null, 'amount_paisa' => Money::toPaisa((string) $row['amount'])], (array) $this->validated('rows')), fn (array $line) => $line['amount_paisa'] > 0));
    }

    public function attributes(): array
    {
        return ['rows.*.kind' => __('rentals.boxes.kind'), 'rows.*.label' => __('rentals.boxes.label'), 'rows.*.amount' => __('rentals.boxes.amount')];
    }

    protected function getRedirectUrl(): string
    {
        return route('panel.rentals.show', $this->route('rental')).'#charges';
    }
}
