<?php

namespace App\Modules\StaffFunds\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\StaffFunds\Models\SalaryTaxYear;
use App\Modules\StaffFunds\Support\FundSettings;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** M79.10 What an employee told for the tax on their salary. An empty TIN leaves the saved one as it is; the box takes it away. Added by hand (batch 26). */
class TaxCardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['dependants', 'investment', 'before_income', 'before_tax'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['is_on' => $this->boolean('is_on'), 'no_tin' => $this->boolean('no_tin'), 'tin' => is_string($this->input('tin')) ? (preg_replace('/\D/', '', (string) BanglaInput::digits($this->input('tin'))) ?: null) : null]);
    }

    public function rules(): array
    {
        return [
            'is_on' => ['boolean'], 'category' => ['required', ...FieldRules::oneOf(SalaryTaxYear::CATEGORIES)], 'dependants' => ['nullable', ...FieldRules::count(0, (int) FundSettings::get('dependants_max'))],
            'tin' => ['nullable', 'digits_between:10,12'], 'no_tin' => ['boolean'], 'year' => ['required', 'regex:/^20\d{2}-\d{2}$/'],
            'investment' => ['nullable', ...FieldRules::moneyOrZero()], 'before_income' => ['nullable', ...FieldRules::moneyOrZero()], 'before_tax' => ['nullable', ...FieldRules::moneyOrZero()],
        ];
    }

    /** @return array<string, mixed> as TaxCards::save() wants it */
    public function card(): array
    {
        $paisa = fn (string $key) => Money::toPaisa((string) ($this->validated($key) ?: '0'));
        $tin = $this->validated('tin');

        return ['is_on' => $this->boolean('is_on'), 'category' => (string) $this->validated('category'), 'dependants' => (string) (int) $this->validated('dependants'), 'told_year' => (string) $this->validated('year'),
            'investment_paisa' => $paisa('investment'), 'before_income_paisa' => $paisa('before_income'), 'before_tax_paisa' => $paisa('before_tax')] + ($this->boolean('no_tin') ? ['tin' => null] : ($tin === null ? [] : ['tin' => $tin]));
    }

    public function attributes(): array
    {
        return (array) __('salary_tax.fields');
    }
}
