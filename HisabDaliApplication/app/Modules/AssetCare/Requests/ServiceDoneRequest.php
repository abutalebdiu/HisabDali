<?php

namespace App\Modules\AssetCare\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\AssetCare\Support\AssetCareSettings;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Ledger\Support\Money;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M33.03 A service was done. The cost is only for those who may write expenses, the paper for those who may add papers. Added by hand (batch 21). */
class ServiceDoneRequest extends FormRequest
{
    public const COST_KEY = 'core.ledger.expense.create';

    public const PAPER_KEY = 'core.document.document.create';

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['value', 'cost'];
    }

    protected function textFields(): array
    {
        return ['work'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['done_on' => is_string($this->input('done_on')) ? trim((string) BanglaInput::digits($this->input('done_on'))) : $this->input('done_on')]);
    }

    public function rules(): array
    {
        $cost = Access::allows(self::COST_KEY);
        $pays = $cost && is_numeric($this->input('cost')) && (float) $this->input('cost') > 0;
        $now = $pays && $this->input('pay') !== 'due';

        return [
            'form_key' => ['required', 'uuid'],
            'done_on' => ['required', ...FieldRules::businessDate()],
            'value' => ['nullable', 'numeric', 'decimal:0,1', 'min:0', 'max:'.(int) AssetCareSettings::get('value_max')],
            'work' => ['nullable', ...FieldRules::longText(500)],
            'party_id' => ['nullable', 'uuid', Rule::exists('parties', 'id')->where('business_id', CurrentBusiness::id())],
            'cost' => $cost ? ['nullable', ...FieldRules::moneyOrZero()] : ['exclude'],
            'pay' => $pays ? ['required', ...FieldRules::oneOf(['now', 'due'])] : ['exclude'],
            'account_id' => $pays ? ['required', ...FieldRules::oneOf(array_keys(CategoryVouchers::categoryOptions('expense')))] : ['exclude'],
            'payment_account_id' => $now ? ['required', ...FieldRules::oneOf(array_keys(MoneyAccounts::options()))] : ['exclude'],
            'paper' => Access::allows(self::PAPER_KEY) ? ['nullable', 'file', 'mimes:'.implode(',', (array) config('hisabdali.documents.mimes')), 'max:'.(int) config('hisabdali.documents.max_kb')] : ['exclude'],
        ];
    }

    /** @return array<string, mixed> as AssetServices::done() takes it */
    public function details(): array
    {
        $v = fn (string $key) => ($x = $this->validated($key)) === '' ? null : $x;

        return [
            'form_key' => strtolower((string) $v('form_key')), 'done_on' => (string) $v('done_on'), 'value' => $v('value') === null ? null : (float) $v('value'), 'work' => $v('work'), 'party_id' => $v('party_id'),
            'cost_paisa' => $v('cost') === null ? 0 : Money::toPaisa((string) $v('cost')), 'pay' => $v('pay'), 'account_id' => $v('account_id'), 'payment_account_id' => $v('payment_account_id'),
        ];
    }

    public function attributes(): array
    {
        return (array) __('asset_care.fields');
    }
}
