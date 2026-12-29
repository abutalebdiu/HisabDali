<?php

namespace App\Modules\FurnitureOrders\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\FurnitureOrders\Models\FurnitureOrder;
use App\Modules\FurnitureOrders\Models\FurnitureOrderPiece;
use App\Modules\FurnitureOrders\Support\FurnitureSettings;
use App\Modules\Ledger\Support\Money;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M71.01 A quote or an order as the page sends it: a new one, or a change with its pieces by their id. First made by hisab:crud, then changed by hand (batch 42). What only who sees the money may write is taken out here; everything is looked at again by Support\FurnitureOrders. */
class FurnitureOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['pieces.*.qty', 'pieces.*.price', 'discount_value', 'paid', 'ready_on', 'valid_until'];
    }

    protected function mobileFields(): array
    {
        return ['mobile'];
    }

    protected function textFields(): array
    {
        return ['name', 'place', 'note', 'reason', 'pieces.*.what', 'pieces.*.wood', 'pieces.*.finish', 'pieces.*.design'];
    }

    public function rules(): array
    {
        $money = ['nullable', ...FieldRules::moneyOrZero(), 'max:'.FurnitureSettings::get('price_max')];
        $side = ['nullable', 'string', 'max:24', 'regex:/^[0-9০-৯][0-9০-৯.,\/\s\'"′″]*((ফুট|ফিট|ইঞ্চি|সুতা|ft|feet|foot|in|inch|inches)?[0-9০-৯.,\/\s\'"′″]*)*$/u'];
        // A mobile number belongs to the customer: these words are printed for the workshop.
        $number = 'not_regex:/[0০][1১][3-9৩-৯](?:[\s\-]*[0-9০-৯]){8}/u';
        $words = fn (int $most) => ['nullable', $number, ...FieldRules::shortText($most)];

        return [
            'form_key' => [$this->isMethod('POST') ? 'required' : 'nullable', 'uuid'],
            'quote' => ['nullable', 'boolean'],
            'party_id' => ['nullable', 'uuid'], 'name' => ['nullable', ...FieldRules::shortText(100)], 'mobile' => ['nullable', ...FieldRules::mobile()], 'same_person' => ['nullable', 'boolean'],
            'ready_on' => ['nullable', 'date_format:Y-m-d'], 'valid_until' => ['nullable', 'date_format:Y-m-d'], 'place' => ['nullable', ...FieldRules::shortText(300)], 'note' => ['nullable', 'string', $number, 'max:500'],
            'pieces' => ['nullable', 'array', 'max:'.((int) FurnitureSettings::get('pieces_max') + 5)], 'pieces.*' => ['array'],
            'pieces.*.id' => ['nullable', 'uuid'], 'pieces.*.gone' => ['nullable', 'boolean'],
            'pieces.*.what' => $words(80), 'pieces.*.qty' => ['nullable', ...FieldRules::count(1, (int) FurnitureSettings::get('qty_max'))],
            'pieces.*.length' => $side, 'pieces.*.width' => $side, 'pieces.*.height' => $side, 'pieces.*.unit' => ['nullable', ...FieldRules::oneOf(FurnitureOrderPiece::UNITS)],
            'pieces.*.wood' => $words(80), 'pieces.*.finish' => $words(80), 'pieces.*.design' => $words(300), 'pieces.*.price' => $money,
            'discount_type' => ['nullable', ...FieldRules::oneOf(['amount', 'percent'])], 'discount_value' => $money,
            'paid' => $money, 'account_id' => ['nullable', 'uuid', Rule::exists('accounts', 'id')->where('business_id', CurrentBusiness::id())->where('is_payment_account', true)->where('status', 'active')],
            'reason' => ['nullable', ...FieldRules::shortText(200)],
        ];
    }

    /** As FurnitureOrders::create() takes it. @return array<string, mixed> */
    public function details(): array
    {
        $v = $this->validated();
        // Without the right to see prices none can be agreed: it is written as a quote.
        $quote = ! empty($v['quote']) || ! Access::allows('commerce.furniture.money.view');

        return $this->facts($v) + ['form_key' => $v['form_key'], 'quote' => $quote, 'amount' => ! $quote && Access::allows('commerce.furniture.money.take') ? ($v['paid'] ?? null) : null, 'account_id' => $v['account_id'] ?? null];
    }

    /** As FurnitureOrders::change() takes it. @return array<string, mixed> */
    public function changes(?FurnitureOrder $order = null): array
    {
        $v = $this->validated();
        $out = $this->facts($v) + ['reason' => $v['reason'] ?? null];

        // The customer of an order stays; only a quote may get another.
        return $order?->isQuote() ? $out : array_diff_key($out, array_flip(['party_id', 'name', 'mobile', 'same_person']));
    }

    /** @param array<string, mixed> $v @return array<string, mixed> */
    private function facts(array $v): array
    {
        $sees = Access::allows('commerce.furniture.money.view');
        $out = ['party_id' => $v['party_id'] ?? null, 'name' => $v['name'] ?? null, 'mobile' => $v['mobile'] ?? null, 'same_person' => ! empty($v['same_person']), 'ready_on' => $v['ready_on'] ?? null, 'valid_until' => $v['valid_until'] ?? null, 'place' => $v['place'] ?? null, 'note' => $v['note'] ?? null, 'pieces' => []];

        foreach ((array) ($v['pieces'] ?? []) as $at => $row) {
            $row['qty'] = filled($row['qty'] ?? null) ? (int) $row['qty'] : 1;
            // Who does not see prices says nothing about them: what stands stays.
            $sees && $row['price_paisa'] = filled($row['price'] ?? null) ? Money::toPaisa((string) $row['price']) : null;
            unset($row['price']);
            $out['pieces'][] = ['at' => $at] + $row;
        }

        // A discount is given by who may (money.manage); what stands stays.
        return $sees && Access::allows('commerce.furniture.money.manage') ? $out + ['discount_type' => $v['discount_type'] ?? 'amount', 'discount_value' => $v['discount_value'] ?? null] : $out;
    }

    public function messages(): array
    {
        return array_fill_keys(['note.not_regex', 'pieces.*.what.not_regex', 'pieces.*.wood.not_regex', 'pieces.*.finish.not_regex', 'pieces.*.design.not_regex'], __('furniture_orders.errors.number_in_words'))
            + array_fill_keys(['pieces.*.length.regex', 'pieces.*.width.regex', 'pieces.*.height.regex'], __('furniture_orders.errors.side'));
    }

    public function attributes(): array
    {
        $words = (array) __('furniture_orders.fields');

        return $words + collect(['what', 'qty', 'length', 'width', 'height', 'unit', 'wood', 'finish', 'design', 'price'])->mapWithKeys(fn (string $f) => ['pieces.*.'.$f => $words[$f]])->all();
    }
}
