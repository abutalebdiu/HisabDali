<?php

namespace App\Modules\ServiceBooks\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\Money;
use App\Modules\ServiceBooks\Support\BooksSettings;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M81.11 A cost of one job, on the page of its booking. Added by hand (batch 23). */
class JobExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['job_day', 'job_amount'];
    }

    protected function textFields(): array
    {
        return ['job_note'];
    }

    public function rules(): array
    {
        $in = fn (array $options) => Rule::in(array_map('strval', array_keys($options)));

        return [
            'job_amount' => ['required', ...FieldRules::money()],
            'job_category' => ['required', 'string', $in(CategoryVouchers::categoryOptions('expense'))],
            'job_account' => ['required', 'string', $in(MoneyAccounts::options())],
            'job_day' => ['required', ...FieldRules::businessDate()],
            'job_note' => ['nullable', ...FieldRules::shortText((int) BooksSettings::get('note'))],
            'job_key' => ['required', 'uuid'],
        ];
    }

    /** What CategoryVouchers::record() takes. @return array<string, mixed> */
    public function values(): array
    {
        $paisa = Money::toPaisa((string) $this->validated('job_amount'));

        return [
            'voucher_date' => (string) $this->validated('job_day'), 'notes' => $this->validated('job_note') ?: null, 'client_uuid' => (string) $this->validated('job_key'),
            'lines' => [['account_id' => (string) $this->validated('job_category'), 'amount_paisa' => $paisa, 'description' => $this->validated('job_note') ?: null]],
            'payments' => [['account_id' => (string) $this->validated('job_account'), 'amount_paisa' => $paisa]],
        ];
    }

    public function attributes(): array
    {
        return (array) __('service_books.fields');
    }
}
