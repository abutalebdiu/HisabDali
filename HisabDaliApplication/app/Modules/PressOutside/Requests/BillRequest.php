<?php

namespace App\Modules\PressOutside\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;

/** M46.05 The bill of a supplier: which works at what sum, his number, what is paid now. Added by hand (batch 29). */
class BillRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['rows.*', 'paid'];
    }

    protected function textFields(): array
    {
        return ['bill_no', 'note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        // Works that are not in this bill come as empty boxes: however many wait, they are left out.
        $this->merge(['rows' => array_filter((array) $this->input('rows', []), filled(...))]);
    }

    public function rules(): array
    {
        return [
            'form_key' => ['required', 'uuid'],
            'party_id' => ['required', 'uuid'],
            'day' => ['required', ...FieldRules::businessDate()],
            'bill_no' => ['nullable', ...FieldRules::shortText(40)],
            'rows' => ['required', 'array', 'max:200'],
            'rows.*' => ['nullable', ...FieldRules::moneyOrZero(), 'max:99999999'],
            'pay_all' => ['nullable', 'boolean'],
            'paid' => ['nullable', ...FieldRules::moneyOrZero(), 'max:9999999999'],
            'account_id' => ['nullable', 'uuid'],
            'note' => ['nullable', ...FieldRules::shortText(200)],
        ];
    }

    public function messages(): array
    {
        return ['rows.required' => __('press_outside.errors.no_sum')];
    }

    public function attributes(): array
    {
        $f = (array) __('press_outside.fields');

        return $f + ['rows.*' => $f['amount']];
    }

    /** @return array<string, mixed> as Support\OutsideBills::write() takes it */
    public function details(): array
    {
        $v = $this->validated();
        $paisa = fn (mixed $taka) => blank($taka) ? 0 : Money::toPaisa((string) $taka);
        $rows = array_map($paisa, $v['rows']);

        return ['form_key' => strtolower((string) $v['form_key']), 'rows' => $rows, 'paid_paisa' => ($v['pay_all'] ?? false) ? array_sum($rows) : $paisa($v['paid'] ?? null)] + $v;
    }
}
