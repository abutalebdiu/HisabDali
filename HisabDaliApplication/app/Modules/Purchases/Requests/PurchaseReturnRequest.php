<?php

namespace App\Modules\Purchases\Requests;

use App\Http\Requests\FormRequest;
use App\Models\Account;
use App\Modules\ConProjects\Support\OwnSites;
use App\Modules\Purchases\Support\PurchaseSettings;
use App\Modules\Stock\Models\StockLocation;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * M11.03 Purchase return (PG-A45): a quantity per stocked line of the
 * purchase (in the line's own unit), the store it leaves from, how much
 * comes off the balance owed and the account money comes back to, and why.
 * The returnable quantity and the values are checked on the server.
 */
class PurchaseReturnRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['lines.*.qty', 'settle_due'];
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        $lines = collect((array) $this->input('lines', []))
            ->filter(fn ($r) => is_array($r) && filled($r['qty'] ?? null) && (float) ($r['qty'] ?? 0) > 0)
            ->all();

        $this->merge(['lines' => $lines]);
    }

    public function rules(): array
    {
        $business = CurrentBusiness::id();
        [$min, $max] = PurchaseSettings::range('return_reason');

        return [
            'voucher_date' => ['required', ...FieldRules::businessDate()],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.qty' => ['required', ...FieldRules::quantity()],
            'lines.*.store_id' => ['nullable', 'uuid', Rule::exists('stock_locations', 'id')->where('business_id', $business)->where('status', StockLocation::ACTIVE), OwnSites::storeRule($this->route('purchase')->lines()->pluck('stock_location_id'))],
            'lines.*.lot_id' => ['nullable', 'uuid'], // batch 37 (M60.04)
            'lines.*.serials' => ['nullable', 'array', 'max:500'], // batch 38 (M63.01)
            'lines.*.serials.*' => ['uuid'],
            'settle_due' => ['nullable', ...FieldRules::moneyOrZero()],
            'refund_account_id' => ['nullable', 'uuid', Rule::exists('accounts', 'id')->where('business_id', $business)->where('is_payment_account', true)->where('status', Account::ACTIVE)],
            'reason' => ['required', 'string', "min:{$min}", "max:{$max}"],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $purchase = $this->route('purchase');
            $date = $purchase instanceof \App\Models\Voucher ? $purchase->voucher_date?->toDateString() : null;

            if ($date && $this->input('voucher_date') && $this->input('voucher_date') < $date) {
                $validator->errors()->add('voucher_date', __('purchase_returns.messages.date_before_purchase'));
            }
        }];
    }

    public function messages(): array
    {
        return ['lines.required' => __('purchase_returns.messages.no_qty')];
    }

    public function attributes(): array
    {
        return [
            'voucher_date' => __('purchase_returns.fields.voucher_date'),
            'lines.*.qty' => __('purchase_returns.fields.qty'),
            'lines.*.store_id' => __('purchase_returns.fields.store_id'),
            'settle_due' => __('purchase_returns.fields.settle_due'),
            'refund_account_id' => __('purchase_returns.fields.refund_account_id'),
            'reason' => __('purchase_returns.fields.reason'),
        ];
    }
}
