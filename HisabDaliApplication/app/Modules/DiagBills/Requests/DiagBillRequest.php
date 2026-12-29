<?php

namespace App\Modules\DiagBills\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\DiagBills\Models\DiagBill;
use App\Modules\DiagBills\Support\DiagBillSettings;
use App\Modules\DiagTests\Support\Tests;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M77.02 A new bill, and what a centre sets for its bills. No field for a name, an illness or a result. Added by hand (batch 45). */
class DiagBillRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may open which form is checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['less', 'less_percent', 'paid', 'day', 'ready_day', 'ready_time'];
    }

    public function rules(): array
    {
        if ($this->routeIs('panel.diag_bills.settings.keep')) {
            return ['less_percent' => ['nullable', ...FieldRules::count(0, 100)], 'owed' => ['required', ...FieldRules::oneOf(DiagBillSettings::OWED)]];
        }

        $money = [...FieldRules::moneyOrZero(), 'max:'.Tests::get('price_max') * DiagBillSettings::get('tests_max')];

        return [
            'tests' => ['required', 'array', 'max:'.DiagBillSettings::get('tests_max')],
            'tests.*' => ['required', 'string', 'uuid'],
            'patient' => ['nullable', 'string', 'uuid'],
            'referrer' => ['nullable', 'string', 'uuid'],
            'less' => ['nullable', ...$money, 'prohibits:less_percent'],
            'less_percent' => ['nullable', ...FieldRules::percent()],
            'less_why' => ['nullable', ...FieldRules::oneOf(DiagBill::LESS_WHY)],
            'pay' => ['required', ...FieldRules::oneOf(['whole', 'part', 'later'])],
            'paid' => ['nullable', 'required_if:pay,part', ...$money],
            'account_id' => ['nullable', 'uuid', Rule::in(array_map(strval(...), array_keys(MoneyAccounts::options())))],
            'day' => ['nullable', ...FieldRules::businessDate()],
            'ready_day' => ['nullable', 'required_with:ready_time', ...FieldRules::planDate()],
            'ready_time' => ['nullable', 'date_format:H:i'],
            'form_key' => ['required', 'uuid'],
        ];
    }

    /** As Bills::write() takes it. @return array<string, mixed> */
    public function values(): array
    {
        $v = $this->validated();
        $paisa = fn (string $k) => filled($v[$k] ?? null) ? Money::toPaisa((string) $v[$k]) : null;

        return [
            'tests' => array_values($v['tests']), 'day' => $v['day'] ?? null, 'less' => $paisa('less'), 'less_percent' => $v['less_percent'] ?? null, 'less_why' => $v['less_why'] ?? null,
            'whole' => $v['pay'] === 'whole', 'paid' => $v['pay'] === 'part' ? $paisa('paid') : 0, 'account_id' => $v['account_id'] ?? null,
            // A day without a time: by the evening.
            'ready_by' => filled($v['ready_day'] ?? null) ? $v['ready_day'].' '.($v['ready_time'] ?? '20:00') : null,
            'patient_id' => $v['patient'] ?? null, 'referrer_id' => $v['referrer'] ?? null, 'form_key' => strtolower((string) $v['form_key']),
        ];
    }

    public function messages(): array
    {
        return ['less.prohibits' => __('diag_bills.errors.less_both'), 'tests.required' => __('diag_bills.errors.no_tests')];
    }

    public function attributes(): array
    {
        return (array) __('diag_bills.fields');
    }
}
