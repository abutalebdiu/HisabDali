<?php

namespace App\Modules\Loans\Requests;

use App\Http\Requests\FormRequest;
use App\Models\Business;
use App\Modules\Loans\Models\Loan;
use App\Modules\Loans\Support\LoanSettings;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/**
 * Validation for the loan's terms (FR-M13.05-13). Added by hand: the
 * amount is not here; it is changed by reversing the first entry.
 */
class LoanTermsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['charge_per_instalment', 'planned_qty', 'agreed_rate', 'instalment', 'instalment_count', 'remind_before_days', 'version'];
    }

    protected function textFields(): array
    {
        return ['name', 'interest_terms', 'notes'];
    }

    private function loan(): Loan
    {
        return $this->route('loan');
    }

    public function rules(): array
    {
        [$min, $max] = LoanSettings::range('name');

        return [
            'name' => ['required', ...FieldRules::shortText($max), "min:{$min}"],
            'version' => ['required', 'integer'],
            ...LoanRequest::termsRules(),
            ...LoanRequest::planRules(),
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }

            $started = $this->loan()->started_on->toDateString();

            if ($this->filled('due_on') && $this->input('due_on') < $started) {
                $v->errors()->add('due_on', __('loans.msg.due_before_start'));
            }

            if ($this->filled('plan_freq') && $this->input('first_due_on') < $started) {
                $v->errors()->add('first_due_on', __('loans.msg.first_due_before_start'));
            }

            LoanRequest::checkCrop($v, $this, $this->loan()->loan_kind);
        });
    }

    public function attributes(): array
    {
        return LoanRequest::fieldNames();
    }

    public function serviceData(Business $business): array
    {
        $v = $this->validated();

        return [
            'name' => $v['name'],
            'version' => (int) $v['version'],
            ...LoanRequest::termsData($v, $this->loan()->loan_kind, $business),
            'plan' => LoanRequest::planData($v),
        ];
    }
}
