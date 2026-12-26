<?php

namespace App\Modules\CompanyDues\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M60.03 Commission of a company: written off what is owed, got in money, or both. The money is an income, for who may write one. Added by hand (batch 36). */
class CompanyBonusRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may open this form is checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['against', 'cash'];
    }

    protected function textFields(): array
    {
        return ['note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['done_on' => is_string($this->input('done_on')) ? trim((string) BanglaInput::digits($this->input('done_on'))) : $this->input('done_on')]);
    }

    public function rules(): array
    {
        $cash = Access::allows('core.ledger.income.create');

        return [
            'form_key' => ['required', 'uuid'],
            'done_on' => ['required', ...FieldRules::businessDate()],
            'against' => ['nullable', ...FieldRules::moneyOrZero()],
            'cash' => $cash ? ['nullable', ...FieldRules::moneyOrZero()] : ['exclude'],
            'account_id' => $cash ? ['nullable', 'uuid', Rule::exists('accounts', 'id')->where('business_id', CurrentBusiness::id())->where('is_payment_account', true)] : ['exclude'],
            'company_target_id' => ['nullable', 'uuid', Rule::exists('company_targets', 'id')->where('business_id', CurrentBusiness::id())->where('party_id', (string) $this->route('party'))],
            'note' => ['nullable', ...FieldRules::shortText(300)],
        ];
    }

    public function attributes(): array
    {
        return array_map(strval(...), (array) __('company_dues.bonus.fields'));
    }

    /** @return array<string, mixed> as Bonuses::write() takes it */
    public function details(): array
    {
        $v = $this->validated();
        $paisa = fn (string $key) => filled($v[$key] ?? null) ? Money::toPaisa((string) $v[$key]) : 0;

        return array_diff_key($v, ['against' => 1, 'cash' => 1]) + ['against_paisa' => $paisa('against'), 'cash_paisa' => $paisa('cash')];
    }
}
