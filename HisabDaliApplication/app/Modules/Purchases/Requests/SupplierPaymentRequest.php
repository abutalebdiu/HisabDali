<?php

namespace App\Modules\Purchases\Requests;

use App\Http\Requests\FormRequest;
use App\Models\Account;
use App\Modules\Purchases\Support\PurchaseSettings;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * M11.02 Supplier payment (PG-A44): who, when, from which money accounts
 * (one or more, "আরেকভাবে দিলাম"), an optional set-off against what the
 * party owes the business, which purchases it pays (oldest first), a note.
 * The set-off limit and the "more than owed" confirmation are checked in
 * the controller and the voucher type with the ledger balance.
 */
class SupplierPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['payments.*.amount', 'setoff_amount'];
    }

    protected function textFields(): array
    {
        return ['notes'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        $this->merge([
            'payments' => collect((array) $this->input('payments', []))->filter(fn ($r) => is_array($r) && filled($r['amount'] ?? null))->values()->all(),
            'purchase_ids' => array_values(array_filter((array) $this->input('purchase_ids', []), 'is_string')),
            'confirm_advance' => $this->boolean('confirm_advance'),
        ]);
    }

    public function rules(): array
    {
        $business = CurrentBusiness::id();

        return [
            'party_id' => ['required', 'uuid', Rule::exists('parties', 'id')->where('business_id', $business)],
            'voucher_date' => ['required', ...FieldRules::businessDate()],
            'payments' => ['array'],
            'payments.*.account_id' => ['required', 'uuid', Rule::exists('accounts', 'id')->where('business_id', $business)->where('is_payment_account', true)->where('status', Account::ACTIVE)],
            'payments.*.amount' => ['required', ...FieldRules::money()],
            'setoff_amount' => ['nullable', ...FieldRules::moneyOrZero()],
            'purchase_ids' => ['array'],
            'purchase_ids.*' => ['uuid'],
            'notes' => ['nullable', ...FieldRules::longText((int) PurchaseSettings::get('notes_max'))],
            'confirm_advance' => ['boolean'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($this->input('payments', []) === [] && (float) $this->input('setoff_amount', 0) <= 0) {
                $validator->errors()->add('payments', __('supplier_payments.messages.amount_required'));
            }
        }];
    }

    public function attributes(): array
    {
        return [
            'party_id' => __('supplier_payments.fields.party_id'),
            'voucher_date' => __('supplier_payments.fields.voucher_date'),
            'payments.*.account_id' => __('supplier_payments.fields.account_id'),
            'payments.*.amount' => __('supplier_payments.fields.amount'),
            'setoff_amount' => __('supplier_payments.fields.setoff_amount'),
            'notes' => __('supplier_payments.fields.notes'),
        ];
    }
}
