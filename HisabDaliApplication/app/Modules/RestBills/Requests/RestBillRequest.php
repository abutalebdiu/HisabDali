<?php

namespace App\Modules\RestBills\Requests;

use App\Http\Requests\FormRequest;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * M82.05 The bill of an order as the page sends it: which plates (only when it
 * is split), the discount, who owes, how it was paid. Money rows with one way
 * of paying and no sum mean "all of it"; 0 means nothing now. Every sum is
 * worked out again by Bills. Added by hand (batch 46).
 */
class RestBillRequest extends FormRequest
{
    /** Ways of paying on one bill: cash, card, bKash, Nagad. */
    public const WAYS = 4;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['lines.*', 'less_value', 'people', 'payments.*.amount'];
    }

    protected function mobileFields(): array
    {
        return ['customer_mobile'];
    }

    protected function textFields(): array
    {
        return ['customer_name', 'notes', 'override_reason'];
    }

    public function rules(): array
    {
        return [
            'form_key' => ['required', 'uuid'],
            'split' => ['nullable', 'boolean'],
            'lines' => ['nullable', 'array', 'max:200'],
            'lines.*' => ['nullable', ...FieldRules::count(0, 9999)],
            'less_type' => ['nullable', Rule::in(['amount', 'percent'])],
            'less_value' => ['nullable', ...FieldRules::moneyOrZero()],
            'people' => ['nullable', ...FieldRules::count(1, 100)],
            'party_id' => ['nullable', 'uuid'],
            'customer_name' => ['nullable', ...FieldRules::shortText(100)],
            'customer_mobile' => ['nullable', ...FieldRules::mobile()],
            'notes' => ['nullable', ...FieldRules::shortText(200)],
        ] + self::payRules();
    }

    /** Also for the form of a parcel that is paid in the same press. @return array<string, mixed> */
    public static function payRules(): array
    {
        return [
            'payments' => ['nullable', 'array', 'max:'.self::WAYS],
            'payments.*.account_id' => ['nullable', 'uuid', Rule::exists('accounts', 'id')->where('business_id', CurrentBusiness::id())->where('is_payment_account', true)->where('status', 'active')],
            'payments.*.amount' => ['nullable', ...FieldRules::moneyOrZero()],
            'override_reason' => ['nullable', ...FieldRules::shortText(200)],
        ];
    }

    public function after(): array
    {
        return [function (Validator $v) {
            if ($this->input('less_type') === 'percent' && is_scalar($n = $this->input('less_value')) && (float) $n > 100) {
                $v->errors()->add('less_value', __('rest_bills.errors.percent'));
            }
        }];
    }

    public function attributes(): array
    {
        return self::payNames() + ['lines.*' => __('rest_bills.plates'), 'less_value' => __('rest_bills.less'), 'people' => __('rest_bills.people'), 'party_id' => __('rest_bills.customer'), 'customer_name' => __('rest_bills.customer_name'), 'customer_mobile' => __('rest_bills.customer_mobile'), 'notes' => __('rest_bills.notes')];
    }

    /** @return array<string, string> */
    public static function payNames(): array
    {
        return ['payments.*.account_id' => __('rest_bills.pay.account'), 'payments.*.amount' => __('rest_bills.pay.amount'), 'override_reason' => __('parties.credit.override_reason')];
    }

    /** What Bills::quote needs. @return array<string, mixed> */
    public function parts(): array
    {
        $v = $this->validated();

        return ['less_type' => $v['less_type'] ?? 'amount', 'less_value' => $v['less_value'] ?? null] + ($this->boolean('split') ? ['lines' => array_map('intval', (array) ($v['lines'] ?? []))] : []);
    }

    /** What Bills::make needs. @return array<string, mixed> */
    public function details(): array
    {
        $v = $this->validated();

        return $this->parts() + self::pay($v) + ['form_key' => $v['form_key'], 'party_id' => $v['party_id'] ?? null, 'customer_name' => $v['customer_name'] ?? null, 'customer_mobile' => $v['customer_mobile'] ?? null, 'notes' => $v['notes'] ?? null];
    }

    /**
     * Only one way of paying can mean "all of it"; beside another one an empty sum is none.
     *
     * @param  array<string, mixed>  $v
     * @return array{payments: list<array{account_id: string, amount: ?string}>, auto_pay: bool, override_reason: ?string}
     */
    public static function pay(array $v): array
    {
        $rows = array_values(array_filter((array) ($v['payments'] ?? []), fn ($r) => filled($r['account_id'] ?? null)));
        $typed = array_values(array_filter($rows, fn ($r) => filled($r['amount'] ?? null)));
        $all = $rows !== [] && $typed === [];

        return ['payments' => $all ? [['account_id' => $rows[0]['account_id'], 'amount' => null]] : $typed, 'auto_pay' => $all, 'override_reason' => $v['override_reason'] ?? null];
    }
}
