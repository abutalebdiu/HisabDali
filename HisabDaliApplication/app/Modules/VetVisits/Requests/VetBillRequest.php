<?php

namespace App\Modules\VetVisits\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Ledger\Support\Money;
use App\Modules\VetFees\Models\VetFee;
use App\Modules\VetVisits\Support\VetSettings;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** Validation for M78.02 The bill of a visit: rows of fees and work, rows of goods, less, money. Added by hand (batch 45). */
class VetBillRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may open this form is checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['discount_value', 'amount', 'fees.*.qty', 'fees.*.rate', 'goods.*.qty', 'goods.*.rate'];
    }

    protected function textFields(): array
    {
        return ['override_reason', 'fees.*.name'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        is_string($this->input('day')) && $this->merge(['day' => trim((string) BanglaInput::digits($this->input('day')))]);
    }

    public function rules(): array
    {
        $sum = ['nullable', ...FieldRules::moneyOrZero(), 'max:9999999'];

        return [
            'form_key' => ['required', 'uuid'],
            'day' => ['nullable', ...FieldRules::businessDate()],
            'fees' => ['nullable', 'array', 'max:60'],
            'fees.*' => ['array'],
            'fees.*.kind' => ['required', ...FieldRules::oneOf(VetFee::KINDS)],
            'fees.*.name' => ['nullable', ...FieldRules::shortText(80)],
            'fees.*.qty' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:100000'],
            'fees.*.rate' => $sum,
            'goods' => ['nullable', 'array', 'max:'.(2 * VetSettings::get('goods_max'))],
            'goods.*' => ['array'],
            'goods.*.item_id' => ['nullable', 'string', 'uuid'],
            'goods.*.vaccine_id' => ['nullable', 'string', 'uuid'],
            'goods.*.lot_id' => ['nullable', 'string', 'uuid'],
            'goods.*.qty' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:1000000'],
            'goods.*.rate' => $sum,
            'discount_type' => ['nullable', 'string', 'in:amount,percent'],
            'discount_value' => $sum,
            'pay' => ['required', 'string', 'in:now,part,due'],
            'amount' => ['nullable', 'required_if:pay,part', ...FieldRules::moneyOrZero()],
            'account_id' => ['nullable', ...FieldRules::oneOf(array_keys(MoneyAccounts::options()))],
            'override_reason' => ['nullable', ...FieldRules::shortText(200)],
        ];
    }

    /** A good that was picked needs how much, and how much needs a good. */
    public function after(): array
    {
        return [function ($validator) {
            foreach (is_array($this->input('goods')) ? $this->input('goods') : [] as $i => $g) {
                if (is_array($g) && filled($g['item_id'] ?? null) && blank($g['vaccine_id'] ?? null) && blank($g['qty'] ?? null) && empty($g['advised'])) {
                    $validator->errors()->add("goods.$i.qty", __('vet_visits.errors.goods_qty'));
                }
            }
        }];
    }

    /** As VisitBills::write() takes it. @return array<string, mixed> */
    public function values(): array
    {
        $v = $this->validated();
        $paisa = fn (?string $taka) => filled($taka) ? Money::toPaisa($taka) : null;
        $v['fees'] = array_map(fn (array $f) => ['kind' => $f['kind'], 'name' => $f['name'] ?? null, 'qty' => (string) ($f['qty'] ?? '0'), 'paisa' => (int) $paisa(isset($f['rate']) ? (string) $f['rate'] : null)], (array) ($v['fees'] ?? []));
        $v['goods'] = array_map(fn (array $g) => ['item_id' => $g['item_id'] ?? null, 'qty' => (string) ($g['qty'] ?? '0'), 'paisa' => $paisa(isset($g['rate']) ? (string) $g['rate'] : null), 'lot_id' => $g['lot_id'] ?? null, 'vaccine_id' => $g['vaccine_id'] ?? null], (array) ($v['goods'] ?? []));

        return $v;
    }

    public function attributes(): array
    {
        $words = array_map(strval(...), (array) __('vet_visits.fields'));

        return $words + ['fees.*.rate' => $words['rate'], 'fees.*.qty' => $words['qty'], 'fees.*.name' => $words['work_name'], 'goods.*.item_id' => $words['goods'], 'goods.*.qty' => $words['qty'], 'goods.*.rate' => $words['rate']];
    }
}
