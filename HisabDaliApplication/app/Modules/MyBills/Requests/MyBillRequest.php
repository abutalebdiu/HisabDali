<?php

namespace App\Modules\MyBills\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\MyBills\Support\MyBills;
use App\Modules\RecurringBills\Models\RecurringBill;
use App\Modules\RecurringBills\Support\BillSettings;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** M56.01 Three questions (name, sum or "it changes", day of the month) and what stands behind "more"; what is left empty gets the usual value. Added by hand (batch 34). */
class MyBillRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may open this form is checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['amount', 'day', 'remind', 'month_of_year'];
    }

    protected function textFields(): array
    {
        return ['name'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['amount_kind' => $this->input('amount_kind', 'fixed'), 'frequency' => $this->input('frequency', 'monthly'), 'remind' => $this->filled('remind') ? $this->input('remind') : (int) MyBills::get('remind_start')]);
    }

    public function rules(): array
    {
        $business = CurrentBusiness::id();
        [$min, $max] = BillSettings::range('name');
        [$first, $last] = BillSettings::range('day_of_month');
        $bill = $this->route('bill');
        $kinds = [...MyBills::KINDS, ...($bill instanceof RecurringBill ? [(string) $bill->bill_kind] : [])];

        return [
            'kind' => ['required', ...FieldRules::oneOf($kinds)],
            'name' => ['required', 'string', "min:{$min}", ...FieldRules::shortText($max)],
            'amount_kind' => ['required', ...FieldRules::oneOf(RecurringBill::AMOUNT_KINDS)],
            'amount' => [$this->input('amount_kind') === 'fixed' ? 'required' : 'nullable', ...FieldRules::money()],
            'day' => ['required', ...FieldRules::count($first, $last)],
            'remind' => ['required', ...FieldRules::count(0, 30)],
            'frequency' => ['required', ...FieldRules::oneOf(MyBills::FREQUENCIES)],
            'month_of_year' => [$this->input('frequency') === 'yearly' ? 'required' : 'nullable', ...FieldRules::count(1, 12)],
            'expense_account_id' => ['nullable', 'uuid', Rule::exists('accounts', 'id')->where('business_id', $business)->where('status', 'active')->where('is_hidden', false)->where('account_type', 'expense')->where('is_category', true)],
            'payment_account_id' => ['nullable', 'uuid', Rule::exists('accounts', 'id')->where('business_id', $business)->where('status', 'active')->where('is_payment_account', true)->where('is_hidden', false)],
            'ends_on' => ['nullable', ...FieldRules::planDate(), 'after_or_equal:'.BillSettings::today()],
            'this_month' => ['nullable', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $bill = $this->route('bill');

            if (! $v->errors()->has('name') && MyBills::nameTaken((string) $this->input('name'), $bill instanceof RecurringBill ? $bill : null)) {
                $v->errors()->add('name', __('my_bills.errors.name_taken'));
            }
        });
    }

    public function attributes(): array
    {
        return (array) __('my_bills.fields');
    }

    /** @return array<string, mixed> for MyBills::save; the sum in paisa */
    public function values(): array
    {
        $v = array_map(fn ($x) => $x === '' ? null : $x, $this->validated());

        return ['name' => trim(preg_replace('/\s+/u', ' ', (string) $v['name'])), 'paisa' => filled($v['amount'] ?? null) ? Money::toPaisa((string) $v['amount']) : null, 'month_of_year' => $v['frequency'] === 'yearly' ? (int) $v['month_of_year'] : null, 'this_month' => $this->boolean('this_month')] + $v;
    }
}
