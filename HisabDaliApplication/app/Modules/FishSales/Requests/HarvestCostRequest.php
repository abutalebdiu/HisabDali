<?php

namespace App\Modules\FishSales\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\FishSales\Support\FishSaleSettings;
use App\Modules\Ledger\Support\Money;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** M85.04 A cost of a harvest that was paid after it, such as the truck. Added by hand (batch 47). */
class HarvestCostRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['costs.*'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['cost_day' => is_string($this->input('cost_day')) ? trim((string) BanglaInput::digits($this->input('cost_day'))) : $this->input('cost_day')]);
    }

    public function rules(): array
    {
        return [
            'form_key' => ['required', 'uuid'],
            'cost_day' => ['required', ...FieldRules::businessDate()],
            'costs' => ['required', 'array:'.implode(',', array_keys(FishSaleSettings::COSTS))],
            'costs.*' => ['nullable', ...FieldRules::moneyOrZero()],
            'cost_account_id' => ['required', ...FieldRules::oneOf(array_keys(MoneyAccounts::options()))],
        ];
    }

    /** @return array<string, mixed> as HarvestCosts::write() takes it */
    public function details(): array
    {
        $v = $this->validated();

        return ['form_key' => strtolower((string) $v['form_key']), 'day' => (string) $v['cost_day'], 'account_id' => $v['cost_account_id'], 'parts' => array_map(fn ($taka) => blank($taka) ? 0 : Money::toPaisa((string) $taka), $v['costs'])];
    }

    public function attributes(): array
    {
        return (array) __('fish_sales.fields') + collect((array) __('fish_sales.costs'))->mapWithKeys(fn (string $name, string $k) => ['costs.'.$k => $name])->all();
    }
}
