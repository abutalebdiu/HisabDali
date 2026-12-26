<?php

namespace App\Modules\Pos\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Pos\Support\PosSettings;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * M14.01 A POS bill: lines (item, unit, quantity, rate, line discount),
 * a bill discount, a picked customer or none (walk-in), money on one or
 * more accounts, the price kind. Empty rows are dropped and Bangla digits
 * become English digits before the rules run. The figures (amounts,
 * discount limits, paid against total, a walk-in paying in full, stock)
 * are worked out again by SaleBuilder and the voucher engine through
 * PosSale. Written by hand (batch 9).
 */
class PosSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['items.*.qty', 'items.*.rate', 'items.*.list_rate', 'items.*.discount_value', 'bill_discount_value', 'payments.*.amount'];
    }

    protected function textFields(): array
    {
        return ['notes', 'override_reason'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        $keep = fn (string $key, callable $filled) => array_values(array_filter((array) $this->input($key, []), fn ($row) => is_array($row) && $filled($row)));

        $this->merge([
            'items' => $keep('items', fn ($r) => filled($r['item_id'] ?? null)),
            'payments' => $keep('payments', fn ($r) => filled($r['amount'] ?? null)),
            'auto_pay' => $this->boolean('auto_pay'),
            'client_uuid' => filled($this->input('client_uuid')) ? $this->input('client_uuid') : null,
        ]);
    }

    public function rules(): array
    {
        $business = CurrentBusiness::id();

        return [
            'kind' => ['nullable', ...FieldRules::oneOf(PosSettings::kinds())],
            'party_id' => ['nullable', 'uuid', Rule::exists('parties', 'id')->where('business_id', $business)->where('status', 'active')],
            'notes' => ['nullable', ...FieldRules::longText(500)],
            'override_reason' => ['nullable', ...FieldRules::shortText(200)],

            'items' => ['required', 'array', 'min:1', 'max:'.(int) PosSettings::get('max_lines')],
            'items.*.item_id' => ['required', 'uuid'],
            'items.*.unit_id' => ['required', 'uuid'],
            'items.*.qty' => ['required', ...FieldRules::quantity()],
            'items.*.rate' => ['required', ...FieldRules::moneyOrZero()],
            'items.*.discount_type' => ['nullable', ...FieldRules::oneOf(['amount', 'percent'])],
            'items.*.discount_value' => ['nullable', ...FieldRules::moneyOrZero()],

            'items.*.numbers' => ['nullable', 'string', 'max:20000'], // batch 38 (M63.01): IMEI or serial as typed or scanned

            'bill_discount_type' => ['nullable', ...FieldRules::oneOf(['amount', 'percent'])],
            'bill_discount_value' => ['nullable', ...FieldRules::moneyOrZero()],

            'payments' => ['array', 'max:'.(int) PosSettings::get('max_payment_lines')],
            'payments.*.account_id' => ['required', 'uuid'],
            'payments.*.amount' => ['required', ...FieldRules::money()],
            // The page filled the one money line with the total itself (PosSale then uses the server's total).
            'auto_pay' => ['boolean'],

            // Added by hand (batch 10, M14.06): the bill's own id, made on the device, and the list price the
            // device had when the line was added (a bill made without internet shows whether the price changed).
            'client_uuid' => ['nullable', 'uuid'],
            'items.*.list_rate' => ['nullable', ...FieldRules::moneyOrZero()],
        ];
    }

    public function messages(): array
    {
        return [
            'items.required' => __('pos.errors.no_lines'),
            'items.min' => __('pos.errors.no_lines'),
            'items.max' => __('pos.errors.too_many_lines', ['max' => PosSettings::get('max_lines')]),
        ];
    }

    /** M12.05 a percent above 100 or a discount above the price is refused, as on the sale form. */
    public function withValidator(Validator $validator): void
    {
        $validator->after(fn (Validator $v) => \App\Modules\Discounts\Support\DiscountInput::check($v, $this->all()));
    }

    public function attributes(): array
    {
        return [
            'party_id' => __('pos.customer'),
            'items.*.item_id' => __('pos.item'),
            'items.*.unit_id' => __('pos.unit'),
            'items.*.qty' => __('pos.qty'),
            'items.*.rate' => __('pos.rate'),
            'items.*.discount_value' => __('pos.line_discount'),
            'bill_discount_value' => __('pos.bill_discount'),
            'payments.*.account_id' => __('pos.pay_account'),
            'payments.*.amount' => __('pos.pay_amount'),
            'override_reason' => __('parties.credit.override_reason'),
            'notes' => __('pos.notes'),
        ];
    }

    /** The data PosSale::create takes. */
    public function serviceData(): array
    {
        $v = $this->validated();

        return [
            'kind' => $v['kind'] ?? null,
            'party_id' => $v['party_id'] ?? null,
            'notes' => $v['notes'] ?? null,
            'override_reason' => $v['override_reason'] ?? null,
            'items' => $v['items'],
            'bill_discount_type' => $v['bill_discount_type'] ?? 'amount',
            'bill_discount_value' => $v['bill_discount_value'] ?? null,
            'payments' => $v['payments'] ?? [],
            'auto_pay' => (bool) ($v['auto_pay'] ?? false),
            'client_uuid' => $v['client_uuid'] ?? null,
        ];
    }
}
