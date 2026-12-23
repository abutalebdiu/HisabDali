<?php

namespace App\Modules\ChargingGarage\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Budgets\Support\Months;
use App\Modules\Ledger\Support\Money;
use App\Modules\Stock\Support\Num;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** M40.04 The electricity bill of a month as it stands on the paper. Added by hand (batch 26). */
class PowerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['bill', 'bill_units'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['month' => BanglaInput::digits($this->input('month'))]);
    }

    public function rules(): array
    {
        return ['month' => ['required', 'date_format:Y-m', 'before_or_equal:'.Months::now()], 'bill' => ['nullable', 'required_with:bill_units', ...FieldRules::moneyOrZero()], 'bill_units' => ['nullable', ...FieldRules::quantity(), 'max:999999999']];
    }

    public function paisa(): ?int
    {
        return blank($this->validated('bill')) ? null : Money::toPaisa((string) $this->validated('bill'));
    }

    public function units(): ?int
    {
        return blank($this->validated('bill_units')) ? null : Num::parse((string) $this->validated('bill_units'), Num::QTY);
    }

    public function attributes(): array
    {
        return (array) __('charging.fields');
    }
}
