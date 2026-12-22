<?php

namespace App\Modules\StaffMoney\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\StaffMoney\Requests\Concerns\TakaAndMonths;
use App\Modules\StaffMoney\Support\Advances;
use App\Modules\StaffMoney\Support\StaffMoneySettings;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * M79.06 An advance: given by the office, asked for by the employee (no
 * account, no day), approved, or a plan for what stood on the books before.
 * Paid back in so many months or so much a month. Added by hand (batch 19).
 */
class StaffAdvanceRequest extends FormRequest
{
    use TakaAndMonths;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['amount', 'months', 'instalment'];
    }

    protected function textFields(): array
    {
        return ['reason', 'note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->digitsIn(['day', 'first_month']);
        // What is not typed in: by months unless only an amount is there.
        $this->merge(['plan_by' => $this->input('plan_by') ?? (blank($this->input('months')) && filled($this->input('instalment')) ? 'amount' : 'months')]);
    }

    public function rules(): array
    {
        [$min, $max] = (array) StaffMoneySettings::get('reason');
        $pays = $this->routeIs('*.staff_advances.store', '*.staff_advances.approve');

        return [
            'employee_id' => [Rule::requiredIf($this->routeIs('*.staff_advances.store', '*.staff_advances.adopt')), 'nullable', 'uuid'],
            'amount' => ['required', ...FieldRules::money()],
            'plan_by' => ['required', ...FieldRules::oneOf(['months', 'amount'])],
            'months' => ['nullable', 'required_if:plan_by,months', ...FieldRules::count(1, (int) StaffMoneySettings::get('months_max'))],
            'instalment' => ['nullable', 'required_if:plan_by,amount', ...FieldRules::money()],
            'first_month' => ['required', 'date_format:Y-m'],
            'reason' => ['nullable', 'string', 'min:'.$min, 'max:'.$max],
            'note' => ['nullable', 'string', 'min:'.$min, 'max:'.$max],
            'account_id' => [Rule::requiredIf($pays), 'nullable', 'uuid'],
            'day' => [Rule::requiredIf($pays), 'nullable', ...FieldRules::businessDate()],
            'key' => [Rule::requiredIf($this->routeIs('*.staff_advances.store')), 'nullable', 'uuid'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $this->checkMonth($validator, 'first_month');

            if ($validator->errors()->isEmpty()) {
                $amount = $this->paisa($this->input('amount'));

                if ($this->input('plan_by') === 'amount' && ($this->paisa($this->input('instalment')) > $amount || intdiv($amount, max(1, $this->paisa($this->input('instalment')))) > (int) StaffMoneySettings::get('months_max'))) {
                    $validator->errors()->add('instalment', __('staff_money.errors.instalment', ['months' => \App\Support\Display::number((int) StaffMoneySettings::get('months_max'))]));
                }
            }
        }];
    }

    public function amount(): int
    {
        return $this->paisa($this->validated('amount'));
    }

    public function instalment(): int
    {
        return $this->validated('plan_by') === 'amount' ? $this->paisa($this->validated('instalment')) : Advances::instalment($this->amount(), (int) $this->validated('months'));
    }

    public function attributes(): array
    {
        return (array) __('staff_advances.fields');
    }
}
