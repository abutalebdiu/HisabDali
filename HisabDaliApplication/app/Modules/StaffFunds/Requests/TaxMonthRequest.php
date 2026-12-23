<?php

namespace App\Modules\StaffFunds\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\StaffFunds\Support\FundSettings;
use App\Support\FieldRules;

/** M79.10 The tax of a month by hand, with why; "again" = as it is worked out. Added by hand (batch 26). */
class TaxMonthRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['tax'];
    }

    protected function textFields(): array
    {
        return ['tax_reason'];
    }

    public function rules(): array
    {
        [$min, $max] = (array) FundSettings::get('reason');

        return $this->boolean('again') ? [] : ['tax' => ['required', ...FieldRules::moneyOrZero()], 'tax_reason' => ['required', 'min:'.$min, ...FieldRules::shortText($max)]];
    }

    public function amount(): ?int
    {
        return $this->boolean('again') ? null : Money::toPaisa((string) $this->validated('tax'));
    }

    public function attributes(): array
    {
        return ['tax' => __('salary_tax.month_tax'), 'tax_reason' => __('staff_funds.fields.reason')];
    }
}
