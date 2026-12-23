<?php

namespace App\Modules\ConBills\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ConBills\Support\BillSettings;
use App\Support\FieldRules;

/** M45.05 How VAT and income tax taken off are treated, as the accountant decided, and the notices about guarantees. Added by hand (batch 28). */
class BillSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['guarantee_days'];
    }

    public function rules(): array
    {
        $way = ['nullable', ...FieldRules::oneOf([BillSettings::APART, BillSettings::COST])];

        return ['bill_vat_as' => $way, 'bill_tax_as' => $way, 'guarantee_days' => ['required', ...FieldRules::count(1, 180)], 'security_notice' => ['nullable', 'boolean']];
    }

    public function attributes(): array
    {
        return ['bill_vat_as' => __('con_bills.settings.bill_vat_as'), 'bill_tax_as' => __('con_bills.settings.bill_tax_as'), 'guarantee_days' => __('con_bills.settings.guarantee_days')];
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        return ['bill_vat_as' => $this->validated('bill_vat_as'), 'bill_tax_as' => $this->validated('bill_tax_as'), 'guarantee_days' => (int) $this->validated('guarantee_days'), 'security_notice' => $this->boolean('security_notice')];
    }
}
