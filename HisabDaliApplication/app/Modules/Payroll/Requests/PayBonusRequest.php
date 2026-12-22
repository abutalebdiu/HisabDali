<?php

namespace App\Modules\Payroll\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Hr\Models\Employee;
use App\Modules\Ledger\Support\Money;
use App\Modules\Payroll\Models\PayBonus;
use App\Modules\Payroll\Support\PayrollSettings;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

/** M79.08 A bonus. Added by hand (batch 19). */
class PayBonusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['amount', 'min_months', 'max_absent', 'max_late'];
    }

    protected function textFields(): array
    {
        return ['name'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $month = is_string($this->input('month')) ? BanglaInput::digits($this->input('month')) : null;
        $attendance = $this->input('kind') === 'attendance';
        $this->merge([
            'employees' => array_values((array) $this->input('employees')), 'month' => $month,
            'min_months' => $this->input('min_months') ?? 0, 'max_absent' => $attendance ? ($this->input('max_absent') ?? 0) : 0, 'max_late' => $attendance ? ($this->input('max_late') ?? 0) : 0,
        ]);
    }

    public function rules(): array
    {
        $percent = $this->input('way') !== 'fixed';

        return [
            'kind' => ['required', ...FieldRules::oneOf(PayBonus::KINDS)],
            'name' => ['required', 'min:2', ...FieldRules::shortText(80)],
            'day' => ['required', ...FieldRules::planDate(), 'before_or_equal:'.Carbon::now('Asia/Dhaka')->addYear()->toDateString()],
            'pay_with' => ['required', ...FieldRules::oneOf(['salary', 'own'])],
            'month' => ['nullable', 'regex:/^20\d{2}-(0[1-9]|1[0-2])$/'],
            'way' => ['required', ...FieldRules::oneOf(PayBonus::WAYS)],
            'amount' => ['required', ...FieldRules::money(), 'max:'.($percent ? 1000 : (int) PayrollSettings::get('max_taka'))],
            'who' => ['required', ...FieldRules::oneOf(['all', 'chosen'])],
            'employees' => ['array', 'max:1000'],
            'employees.*' => ['uuid'],
            'min_months' => ['required', ...FieldRules::count(0, 120)],
            'shorter' => ['required', ...FieldRules::oneOf(['none', 'share'])],
            'max_absent' => ['required', ...FieldRules::count(0, 31)],
            'max_late' => ['required', ...FieldRules::count(0, 31)],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->input('who') === 'chosen' && $this->chosen() === []) {
                $validator->errors()->add('employees', __('payroll.errors.nobody_chosen'));
            }

            // For attendance the whole month is looked at, so the day is in it.
            if ($this->input('kind') === 'attendance' && filled($this->input('month')) && ! str_starts_with((string) $this->input('day'), (string) $this->input('month'))) {
                $validator->errors()->add('month', __('payroll.errors.other_month'));
            }
        }];
    }

    /** @return array<string, mixed> */
    public function details(): array
    {
        $data = $this->validated();
        $attendance = $data['kind'] === 'attendance';
        $month = $data['month'] ?? substr($data['day'], 0, 7);

        return [
            'kind' => $data['kind'], 'name' => $data['name'], 'day' => $attendance ? Carbon::parse($month.'-01')->endOfMonth()->toDateString() : $data['day'], 'pay_with' => $data['pay_with'], 'month' => $month,
            'way' => $data['way'], 'value' => Money::toPaisa((string) $data['amount']), 'for_all' => $data['who'] === 'all', 'employee_ids' => $data['who'] === 'all' ? [] : $this->chosen(),
            'min_months' => (int) $data['min_months'], 'shorter' => $data['shorter'], 'max_absent' => (int) $data['max_absent'], 'max_late' => (int) $data['max_late'],
        ];
    }

    /** Only people of this business. @return list<string> */
    private function chosen(): array
    {
        $ids = array_filter((array) $this->input('employees'), fn ($id) => is_string($id) && \Illuminate\Support\Str::isUuid($id));

        return $ids === [] ? [] : array_map('strval', Employee::query()->whereKey($ids)->orderBy('id')->pluck('id')->all());
    }

    public function attributes(): array
    {
        return (array) __('payroll.bonus.fields');
    }
}
