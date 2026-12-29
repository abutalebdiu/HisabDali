<?php

namespace App\Modules\DiagBills\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\DiagBills\Models\DiagBill;
use App\Modules\DiagBills\Support\Bills;
use App\Modules\DiagBills\Support\DiagBillSettings;
use App\Modules\DiagTests\Support\Tests;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M77.02 A step on a bill that is there: money taken, less, a test left out, money given back, the bill or a receipt taken back. Added by hand (batch 45). */
class DiagBillStepRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may open which form is checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['paid', 'less', 'day'];
    }

    public function rules(): array
    {
        if ($this->routeIs('panel.diag_bills.undo')) {
            return ['reason' => ['required', ...FieldRules::oneOf(Bills::UNDO)]];
        }

        $max = 'max:'.Tests::get('price_max') * DiagBillSettings::get('tests_max');

        return [
            'form_key' => ['required', 'uuid'],
            'account_id' => ['nullable', 'uuid', Rule::in(array_map(strval(...), array_keys(MoneyAccounts::options())))],
        ] + match (true) {
            $this->routeIs('panel.diag_bills.take') => ['paid' => ['nullable', ...FieldRules::money(), $max], 'day' => ['nullable', ...FieldRules::businessDate()]],
            $this->routeIs('panel.diag_bills.less') => ['less' => ['required', ...FieldRules::moneyOrZero(), $max], 'less_why' => ['nullable', ...FieldRules::oneOf(DiagBill::LESS_WHY)]],
            $this->routeIs('panel.diag_bills.cancel') => ['why' => ['required', ...FieldRules::oneOf(DiagBill::CANCEL_WHY)]],
            default => [],
        };
    }

    /** @return array{form_key: string, account_id: ?string} */
    public function base(): array
    {
        return ['form_key' => strtolower((string) $this->validated('form_key')), 'account_id' => $this->validated('account_id')];
    }

    public function paisa(string $field): ?int
    {
        return blank($this->validated($field)) ? null : Money::toPaisa((string) $this->validated($field));
    }

    public function attributes(): array
    {
        return (array) __('diag_bills.fields');
    }
}
