<?php

namespace App\Modules\FactoryBuyers\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Sales\Support\SalesBook;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/**
 * M70.05 An order of a buyer: who, when and where, the goods with a quantity
 * (goods: the list, more: others picked), discount and advance. With PUT only
 * his number, the day, the place and the packing. Started from "php artisan
 * hisab:crud factory_buyer_orders", then hand-edited (batch 42).
 */
class FactoryBuyerOrderRequest extends FormRequest
{
    use TidiesDays;

    public function authorize(): bool
    {
        return true; // permission on the route
    }

    protected function numericFields(): array
    {
        return ['goods.*.qty', 'goods.*.rate', 'more.*.qty', 'more.*.rate', 'discount_value', 'paid'];
    }

    protected function mobileFields(): array
    {
        return ['party_mobile'];
    }

    protected function textFields(): array
    {
        return ['party_name', 'buyer_number', 'place', 'packing', 'note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $list = fn (string $k) => is_array($this->input($k)) ? array_filter($this->input($k), 'is_array') : [];
        $typed = fn (mixed $n) => is_array($n) || (is_numeric($n) ? (float) $n !== 0.0 : filled($n));
        $this->merge($this->days('needed_on') + [
            'goods' => array_filter($list('goods'), fn (array $l) => $typed($l['qty'] ?? null)),
            'more' => array_filter($list('more'), fn (array $l) => $typed($l['qty'] ?? null) || filled($l['item'] ?? null)),
        ]);
    }

    public function rules(): array
    {
        if ($this->isMethod('PUT')) {
            return $this->orderRules();
        }

        $new = Access::allows('core.party.party.create');
        $b = CurrentBusiness::get();

        return $this->orderRules() + [
            'form_key' => ['required', 'uuid'],
            'party_id' => [$new ? 'required_without:party_name' : 'required', 'nullable', 'uuid', Rule::exists('parties', 'id')->where('business_id', $b->getKey())->where('status', 'active')],
            'party_name' => $new ? ['nullable', 'min:2', ...FieldRules::shortText(100)] : ['exclude'],
            'party_mobile' => $new ? ['nullable', ...FieldRules::mobile()] : ['exclude'],
            'goods' => ['nullable', 'array', 'max:300'],
            'goods.*.qty' => ['required', ...FieldRules::quantity()],
            'goods.*.rate' => ['required', ...FieldRules::money()],
            'more' => ['nullable', 'array', 'max:20'],
            'more.*.item' => ['required', 'uuid'],
            'more.*.qty' => ['required', ...FieldRules::quantity()],
            'more.*.rate' => ['required', ...FieldRules::money()],
            'discount_type' => ['nullable', ...FieldRules::oneOf(['percent', 'amount'])],
            'discount_value' => ['nullable', ...($this->input('discount_type') === 'amount' ? FieldRules::moneyOrZero() : FieldRules::percent())],
            'paid' => Access::allows('core.sales.collection.create') ? ['nullable', ...FieldRules::moneyOrZero()] : ['exclude'],
            'account_id' => ['nullable', Rule::in(array_keys(SalesBook::paymentAccounts($b)))],
            'note' => $this->words(300),
        ];
    }

    /** @return array<string, mixed> what BuyerOrders::make() takes */
    public function serviceData(): array
    {
        $v = $this->validated();
        $lines = [];

        foreach ((array) ($v['goods'] ?? []) as $id => $l) {
            $lines[] = ['item_id' => (string) $id, 'qty' => (string) $l['qty'], 'rate' => (string) $l['rate']];
        }
        foreach ((array) ($v['more'] ?? []) as $l) {
            $lines[] = ['item_id' => (string) $l['item'], 'qty' => (string) $l['qty'], 'rate' => (string) $l['rate']];
        }

        return ['lines' => $lines] + $v;
    }

    public function messages(): array
    {
        return $this->orderMessages() + ['party_id.required_without' => __('factory_buyers.errors.party'), 'party_id.required' => __('factory_buyers.errors.party'), 'goods.*.rate.required' => __('factory_buyers.errors.rate'), 'more.*.rate.required' => __('factory_buyers.errors.rate')];
    }
}
