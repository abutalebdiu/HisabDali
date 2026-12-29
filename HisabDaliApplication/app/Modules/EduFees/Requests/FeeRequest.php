<?php

namespace App\Modules\EduFees\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\EduFees\Models\EduCharge;
use App\Modules\EduFees\Models\EduFeeTerm;
use App\Modules\EduFees\Support\FeeSettings;
use App\Modules\EduFees\Support\Receipts;
use App\Modules\EduStudents\Support\Houses;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M73.02, M74.02 The forms of the fees; the route says which one it is. Added by hand (batch 43). */
class FeeRequest extends FormRequest
{
    public const MONTH = 'regex:/^20\d\d-(0[1-9]|1[0-2])$/';

    public function authorize(): bool
    {
        // Who may open which form is checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['sums.*', 'total', 'sum', 'percent', 'taka', 'opening', 'due_day', 'ahead', 'day', 'due_on', 'month', 'from', 'until'];
    }

    protected function textFields(): array
    {
        return ['title'];
    }

    public function rules(): array
    {
        $max = 'max:'.FeeSettings::get('money_max');
        $sum = [...FieldRules::money(), $max];
        $zero = [...FieldRules::moneyOrZero(), $max];
        $month = ['string', self::MONTH];
        $key = ['required', 'uuid'];

        return match ($this->form()) {
            'take.store' => ['total' => ['nullable', ...$sum], 'sums' => ['nullable', 'array', 'max:'.FeeSettings::get('lines_max')], 'sums.*' => ['nullable', ...$zero], 'ahead' => ['nullable', ...FieldRules::count(0, (int) FeeSettings::get('ahead_max'))],
                'account_id' => ['required', 'uuid', Rule::in(array_map(strval(...), array_keys(MoneyAccounts::options())))], 'day' => ['required', ...FieldRules::businessDate()], 'form_key' => $key],
            'receipt.undo' => ['reason' => ['required', ...FieldRules::oneOf(Receipts::UNDO)]],
            'month.open', 'month.back' => ['month' => ['required', ...$month]],
            'ask.store' => ['head_id' => ['required', 'uuid'], 'title' => ['nullable', ...FieldRules::shortText(80)], 'due_on' => ['required', ...FieldRules::planDate()], 'sum' => ['nullable', ...$sum], 'groups' => ['nullable', 'required_without:student', 'array', 'max:200'], 'groups.*' => ['uuid'], 'student' => ['nullable', 'string', 'uuid'], 'form_key' => $key],
            'ask.back' => ['key' => $key],
            'settings.update' => ['due_day' => ['required', ...FieldRules::count(1, 28)], 'auto' => ['nullable', 'boolean']],
            'term.store' => ['head_id' => ['required', 'uuid'], 'kind' => ['required', ...FieldRules::oneOf([EduFeeTerm::TAKES, EduFeeTerm::DISCOUNT])], 'percent' => ['nullable', ...FieldRules::count(1, 100)], 'taka' => ['nullable', ...$sum], 'from' => ['required', ...$month], 'until' => ['nullable', ...$month], 'why' => ['nullable', 'required_if:kind,'.EduFeeTerm::DISCOUNT, ...FieldRules::oneOf(EduFeeTerm::WHY)]],
            'term.end' => ['month' => ['required', ...$month]],
            'opening' => ['opening' => ['required', ...$zero]],
            'let_off' => ['sum' => ['nullable', ...$sum], 'why' => ['required', ...FieldRules::oneOf(EduCharge::LET_OFF)]],
            'change' => ['sum' => ['required', ...$zero], 'why' => ['required', ...FieldRules::oneOf(EduCharge::CHANGED)]],
            default => [],
        };
    }

    /** panel.school_fees.take.store is the form "take.store". */
    public function form(): string
    {
        return (string) preg_replace('/^panel\.('.implode('|', Houses::keys()).')_fees\./', '', (string) $this->route()?->getName());
    }

    public function attributes(): array
    {
        $f = (array) Houses::say($this->house(), 'edu_fees.fields');

        return $f + ['sums.*' => $f['sum'], 'groups.*' => $f['groups']];
    }

    public function messages(): array
    {
        return ['groups.required_without' => Houses::say($this->house(), 'edu_fees.errors.nobody'), 'why.required_if' => __('edu_fees.errors.why')];
    }

    private function house(): string
    {
        return (string) ($this->route()?->defaults['house'] ?? Houses::SCHOOL);
    }

    /** A sum of the form in paisa; null when it is empty. */
    public function paisa(string $field): ?int
    {
        return blank($this->validated($field) ?? null) ? null : Money::toPaisa((string) $this->validated($field));
    }

    /** What was written beside single rows, in paisa; empty boxes are not in it. @return array<string, int> */
    public function sums(): array
    {
        return array_map(fn ($v) => Money::toPaisa((string) $v), array_filter((array) ($this->validated('sums') ?? []), fn ($v) => ! blank($v)));
    }

    /** YYYY-MM of the form as the first day of it. */
    public function month(string $field): ?string
    {
        return blank($this->validated($field) ?? null) ? null : $this->validated($field).'-01';
    }
}
