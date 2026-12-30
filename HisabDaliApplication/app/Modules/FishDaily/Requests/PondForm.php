<?php

namespace App\Modules\FishDaily\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\FishDaily\Support\FishDailySettings;
use App\Modules\FishDaily\Support\Ponds;
use App\Modules\Ledger\Support\Money;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M85.03 What the forms for one or several ponds share: the ponds, how it is shared, the day, and what was paid. Permission stands on the route. Added by hand (batch 47). */
abstract class PondForm extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        is_string($this->input('done_on')) && $this->merge(['done_on' => trim((string) BanglaInput::digits($this->input('done_on')))]);
    }

    /** @return array<string, mixed> */
    protected function pondRules(): array
    {
        return ['form_key' => ['required', 'uuid'], 'done_on' => ['required', ...FieldRules::businessDate()], 'ponds' => ['required', 'array', 'min:1', 'max:100'], 'ponds.*' => ['uuid'], 'how' => ['nullable', ...FieldRules::oneOf(Ponds::HOW)], 'of_cycle' => ['nullable', 'string', 'regex:/^('.Ponds::ALONE.'|[0-9a-f-]{36})$/i']];
    }

    /** Price and how it was paid, for who may write money. @return array<string, mixed> */
    protected function payRules(bool $bought): array
    {
        if (! $bought || ! Access::allows('agri.livestock.money.create')) {
            return array_fill_keys(['cost', 'pay', 'payment_account_id', 'party_id'], ['exclude']);
        }

        return [
            'cost' => ['required', ...FieldRules::money(), 'gt:0'], 'pay' => ['required', ...FieldRules::oneOf(['now', 'due'])],
            'payment_account_id' => $this->input('pay') === 'due' ? ['exclude'] : ['required', ...FieldRules::oneOf(array_keys(MoneyAccounts::options()))],
            'party_id' => ['nullable', 'required_if:pay,due', 'uuid', Rule::exists('parties', 'id')->where('business_id', CurrentBusiness::id())],
        ];
    }

    /** @return array<string, mixed> what was validated, the price in paisa */
    public function values(): array
    {
        $v = $this->validated();
        $v['cost_paisa'] = blank($v['cost'] ?? null) ? 0 : Money::toPaisa((string) $v['cost']);
        unset($v['cost']);

        return $v;
    }

    public function messages(): array
    {
        return ['ponds.required' => __('fish_daily.errors.ponds'), 'party_id.required_if' => __('fish_daily.errors.party'), 'of_cycle.regex' => __('fish_daily.errors.of_cycle')];
    }

    public function attributes(): array
    {
        return array_map(strval(...), (array) __('fish_daily.fields'));
    }

    /** @return list<string> */
    protected static function looks(): array
    {
        return (array) FishDailySettings::get('looks');
    }
}
