<?php

namespace App\Modules\BakeOrders\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Sales\Support\SalesBook;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/**
 * M67.03 An order on the telephone: the customer, the day, the goods with a
 * quantity (goods: the list, more: others picked), discount and advance.
 * Started from "php artisan hisab:crud bake_orders", then hand-edited (batch 40).
 */
class BakeOrderRequest extends FormRequest
{
    use Tidies;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['goods.*.qty', 'goods.*.rate', 'more.*.qty', 'more.*.rate', 'carry', 'discount_value', 'paid'];
    }

    protected function mobileFields(): array
    {
        return ['party_mobile'];
    }

    protected function textFields(): array
    {
        return ['party_name', 'place', 'cake_words', 'packing', 'note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $list = fn (string $k) => is_array($this->input($k)) ? array_filter($this->input($k), 'is_array') : [];
        $typed = fn (mixed $n) => is_array($n) || (is_numeric($n) ? (float) $n !== 0.0 : filled($n));
        $this->merge($this->days('needed_on', 'needed_at') + [
            'goods' => array_filter($list('goods'), fn (array $l) => $typed($l['qty'] ?? null)),
            'more' => array_filter($list('more'), fn (array $l) => $typed($l['qty'] ?? null) || filled($l['item'] ?? null)),
        ]);
    }

    public function rules(): array
    {
        $new = Access::allows('core.party.party.create');
        $b = CurrentBusiness::get();

        return $this->eventRules() + [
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
            'carry' => ['nullable', ...FieldRules::moneyOrZero()],
            'discount_type' => ['nullable', ...FieldRules::oneOf(['percent', 'amount'])],
            'discount_value' => ['nullable', ...($this->input('discount_type') === 'amount' ? FieldRules::moneyOrZero() : FieldRules::percent())],
            'paid' => Access::allows('core.sales.collection.create') ? ['nullable', ...FieldRules::moneyOrZero()] : ['exclude'],
            'account_id' => ['nullable', Rule::in(array_keys(SalesBook::paymentAccounts($b)))],
            // Printed on the sheet of the kitchen too: no mobile number (a day with its hour may stand there).
            'note' => ['nullable', 'not_regex:/[0০][1১][3-9৩-৯](?:[\s\-]*[0-9০-৯]){8}/u', ...FieldRules::shortText(300)],
        ];
    }

    /** @return array<string, mixed> what BakeOrders::make() takes */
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
        return $this->eventMessages() + ['note.not_regex' => __('bake_orders.errors.number_in_words'), 'party_id.required_without' => __('bake_orders.errors.party'), 'party_id.required' => __('bake_orders.errors.party'), 'goods.*.rate.required' => __('bake_orders.errors.rate'), 'more.*.rate.required' => __('bake_orders.errors.rate')];
    }
}
