<?php

namespace App\Modules\ServiceWarranty\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\ServiceWarranty\Models\ServiceCompensation;
use App\Modules\ServiceWarranty\Support\Compensations;
use App\Support\FieldRules;

/** M81.13 The admin's three forms: decide on a sum, write down that the buyer has it, take it back. The limit is looked at in Compensations. Added by hand (batch 24). */
class CompensationRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may decide is checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['comp_amount'];
    }

    protected function textFields(): array
    {
        return ['comp_reason', 'comp_reference', 'comp_why'];
    }

    public function rules(): array
    {
        return match (true) {
            $this->routeIs('admin.service_compensations.decide') => ['comp_amount' => ['required', ...FieldRules::money()], 'comp_reason' => ['required', 'min:5', ...FieldRules::longText(500)]],
            $this->routeIs('admin.service_compensations.paid') => ['comp_from' => ['required', ...FieldRules::oneOf([ServiceCompensation::FROM_US, ServiceCompensation::FROM_PROVIDER])], 'comp_method' => ['required', ...FieldRules::oneOf(Compensations::METHODS)], 'comp_reference' => ['required', 'min:2', ...FieldRules::shortText(60)]],
            default => ['comp_why' => ['required', 'min:5', ...FieldRules::shortText(300)]],
        };
    }

    public function paisa(): int
    {
        return Money::toPaisa((string) $this->validated('comp_amount'));
    }

    public function attributes(): array
    {
        $w = fn (string $key) => (string) __('service_warranty.comp.'.$key);

        return ['comp_amount' => $w('amount'), 'comp_reason' => $w('reason'), 'comp_from' => $w('from'), 'comp_method' => $w('method'), 'comp_reference' => $w('reference'), 'comp_why' => $w('why')];
    }
}
