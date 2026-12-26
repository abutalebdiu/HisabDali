<?php

namespace App\Modules\PaddyBuys\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Ledger\Support\Money;
use App\Modules\LivestockBooks\Requests\TradeRequest;
use App\Modules\MillRuns\Requests\WeighsMill;
use App\Modules\MillRuns\Support\MillSettings;
use App\Modules\PaddyBuys\Support\PaddyBuys;
use App\Modules\Purchases\Support\PurchaseSettings;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** M61.01 Paddy bought: whose, how much on the scale, what was taken off, the price of a maund, what was paid. Added by hand (batch 37). */
class PaddyBuyRequest extends FormRequest
{
    use WeighsMill;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['maunds', 'kilos', 'sacks', 'off', 'maund_price', 'carriage', 'labour', 'moisture', 'paid'];
    }

    protected function textFields(): array
    {
        return ['party_name', 'note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->readDay();
    }

    public function rules(): array
    {
        $b = CurrentBusiness::id();
        $spent = array_filter(['carriage', 'labour'], fn (string $c) => is_numeric($this->input($c)) && (float) $this->input($c) > 0) !== [];

        return [
            'form_key' => ['required', 'uuid'],
            'day' => ['required', ...FieldRules::businessDate()],
            'item_id' => ['required', 'uuid', Rule::exists('mill_goods', 'item_id')->where('business_id', $b)],
            'store_id' => ['nullable', 'uuid', Rule::exists('stock_locations', 'id')->where('business_id', $b)],
            'sacks' => ['nullable', ...FieldRules::count(0, (int) MillSettings::get('sacks_max'))],
            'off_how' => ['nullable', ...FieldRules::oneOf(PaddyBuys::OFF)],
            'off' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:'.($this->input('off_how') === 'maund' ? 40 : (int) MillSettings::get('kg_max'))],
            'maund_price' => ['required', ...FieldRules::money()],
            'carriage' => ['nullable', ...FieldRules::moneyOrZero(), 'max:9999999.99'],
            'labour' => ['nullable', ...FieldRules::moneyOrZero(), 'max:9999999.99'],
            'moisture' => ['nullable', 'numeric', 'decimal:0,1', 'min:0.1', 'max:'.(int) MillSettings::get('moisture_max')],
            'party_id' => ['nullable', 'uuid', Rule::exists('parties', 'id')->where('business_id', $b)->where('status', 'active')],
            'party_name' => Access::allows(TradeRequest::PARTY_KEY) ? ['nullable', ...FieldRules::personName()] : ['exclude'],
            'pay' => ['required', ...FieldRules::oneOf(['full', 'part', 'none'])],
            'paid' => $this->input('pay') === 'part' ? ['required', ...FieldRules::money()] : ['exclude'],
            'account_id' => [$this->input('pay') === 'none' && ! $spent ? 'nullable' : 'required', ...FieldRules::oneOf(array_keys(MoneyAccounts::options()))],
            'note' => ['nullable', ...FieldRules::shortText(min(300, (int) PurchaseSettings::get('notes_max')))],
        ] + $this->weightRules('');
    }

    public function after(): array
    {
        return [function (Validator $v) {
            ! $v->errors()->hasAny(['maunds', 'kilos']) && $this->noWeight('') && $v->errors()->add('kilos', __('mill_runs.errors.weight'));
            // A name typed beside a chosen one: which of the two is meant?
            $this->filled('party_id') && $this->filled('party_name') && Access::allows(TradeRequest::PARTY_KEY) && $v->errors()->add('party_name', __('purchases.messages.party_twice'));
        }];
    }

    /** As PaddyBuys::write() takes it; one maund is $maund thousandths of a kilo. @return array<string, mixed> */
    public function details(int $maund): array
    {
        $v = $this->validated();
        $paisa = fn (string $k) => blank($v[$k] ?? null) ? 0 : Money::toPaisa((string) $v[$k]);

        return [
            'form_key' => strtolower((string) $v['form_key']), 'day' => $v['day'], 'item_id' => $v['item_id'], 'store_id' => ($v['store_id'] ?? '') ?: null, 'sacks' => ($v['sacks'] ?? null) === null ? null : (int) $v['sacks'], 'gross' => $this->weight('', $maund),
            'off_how' => ($v['off_how'] ?? '') ?: 'maund', 'off' => self::milli($v['off'] ?? null), 'maund_price_paisa' => $paisa('maund_price'), 'carriage_paisa' => $paisa('carriage'), 'labour_paisa' => $paisa('labour'), 'moisture' => $v['moisture'] ?? null,
            'party_id' => ($v['party_id'] ?? '') ?: null, 'party_name' => $v['party_name'] ?? null, 'pay' => $v['pay'], 'paid_paisa' => $paisa('paid'), 'account_id' => ($v['account_id'] ?? '') ?: null, 'note' => $v['note'] ?? null,
        ];
    }

    public function attributes(): array
    {
        return array_map(strval(...), (array) __('paddy_buys.fields'));
    }
}
