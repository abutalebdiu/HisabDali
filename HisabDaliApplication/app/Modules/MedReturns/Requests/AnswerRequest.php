<?php

namespace App\Modules\MedReturns\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Ledger\Support\Money;
use App\Modules\MedReturns\Models\MedReturnAnswerLine;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** Validation for M83.04: what the company said to medicine that was given back. Returns::answer() checks the quantities. Added by hand (batch 46). */
class AnswerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the route asks (permission middleware)
    }

    protected function numericFields(): array
    {
        return ['less', 'cash', 'rows.*.qty', 'rows.*.came_qty', 'rows.*.came_sum'];
    }

    protected function textFields(): array
    {
        return ['note', 'rows.*.came_lot'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        is_string($this->input('answered_on')) && $this->merge(['answered_on' => trim((string) BanglaInput::digits($this->input('answered_on')))]);

        if (is_array($this->input('rows'))) {
            $this->merge(['rows' => array_map(fn ($r) => is_array($r) && is_string($r['came_expires_on'] ?? null) ? ['came_expires_on' => trim((string) BanglaInput::digits($r['came_expires_on']))] + $r : $r, $this->input('rows'))]);
        }
    }

    public function rules(): array
    {
        $sum = ['nullable', ...FieldRules::moneyOrZero(), 'max:99999999'];

        return [
            'form_key' => ['required', 'string', 'uuid'],
            'answered_on' => ['required', ...FieldRules::businessDate()],
            'note' => ['nullable', ...FieldRules::shortText(300)],
            'all' => ['nullable', ...FieldRules::oneOf(['money', 'lost', 'back'])],
            'less' => $sum,
            'cash' => $sum,
            'account_id' => ['nullable', ...FieldRules::oneOf(array_map(strval(...), array_keys(MoneyAccounts::options())))],
            'rows' => ['nullable', 'array', 'max:100'],
            'rows.*' => ['array'],
            'rows.*.how' => ['nullable', ...FieldRules::oneOf(MedReturnAnswerLine::HOW)],
            'rows.*.qty' => ['nullable', ...FieldRules::quantity(), 'gt:0'],
            'rows.*.unit_id' => ['nullable', 'string', 'uuid'],
            'rows.*.came_qty' => ['nullable', ...FieldRules::quantity(), 'gt:0'],
            'rows.*.came_unit_id' => ['nullable', 'string', 'uuid'],
            'rows.*.came_lot' => ['nullable', ...FieldRules::shortText(40)],
            'rows.*.came_expires_on' => ['nullable', 'string', 'date_format:Y-m-d'],
            'rows.*.came_sum' => $sum,
        ];
    }

    /** As Returns::answer() takes it. @return array<string, mixed> */
    public function values(): array
    {
        $v = $this->validated();
        $paisa = fn (mixed $taka) => filled($taka) ? Money::toPaisa((string) $taka) : null;

        return [
            'less_paisa' => (int) $paisa($v['less'] ?? null), 'cash_paisa' => (int) $paisa($v['cash'] ?? null),
            'rows' => array_map(fn (array $r) => ['came_paisa' => $paisa($r['came_sum'] ?? null)] + $r, (array) ($v['rows'] ?? [])),
        ] + $v;
    }

    public function attributes(): array
    {
        $out = (array) __('med_returns.fields');

        foreach (['how', 'qty', 'unit_id', 'came_qty', 'came_unit_id', 'came_lot', 'came_expires_on', 'came_sum'] as $key) {
            $out['rows.*.'.$key] = __('med_returns.fields.'.$key);
        }

        return $out;
    }
}
