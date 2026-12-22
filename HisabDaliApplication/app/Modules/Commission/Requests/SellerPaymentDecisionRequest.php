<?php

namespace App\Modules\Commission\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Commission\Models\SellerPayment;
use App\Modules\Commission\Support\SellerPayments;
use App\Modules\Ledger\Support\Money;
use App\Modules\SmsPurchases\Support\SmsOrders;
use App\Modules\SmsPurchases\Support\SmsPurchaseSettings as S;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/** M18.09 The admin's answer to a payment: what really came in (another sum than the seller said needs a note), or why not. Added by hand (batch 14). */
class SellerPaymentDecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    private function approving(): bool
    {
        return $this->routeIs('admin.seller_payments.approve');
    }

    protected function numericFields(): array
    {
        return ['amount_received'];
    }

    protected function textFields(): array
    {
        return ['note', 'reject_reason'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        if ($this->filled('txn_id_corrected')) {
            $this->merge(['txn_id_corrected' => SmsOrders::cleanTxn($this->input('txn_id_corrected'))]);
        }
    }

    public function rules(): array
    {
        $text = ['string', 'min:'.S::get('reason_min'), 'max:'.S::get('reason_max')];

        return $this->approving() ? [
            'amount_received' => ['required', ...FieldRules::money()],
            'note' => ['nullable', ...$text],
            'txn_id_corrected' => ['nullable', 'string', 'regex:'.S::get('txn_admin_pattern')],
        ] : ['reject_reason' => ['required', ...$text]];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            /** @var SellerPayment $payment */
            $payment = $this->route('sellerPayment');

            if (! $payment->isPending()) {
                $validator->errors()->add('status', __('invoice_payments.msg.not_pending'));

                return;
            }

            if (! $this->approving() || $validator->errors()->isNotEmpty()) {
                return;
            }

            if (! $this->filled('note') && Money::toPaisa((string) $this->input('amount_received')) !== (int) $payment->amount_paid_paisa) {
                $validator->errors()->add('note', __('seller_dues.errors.note_needed', ['amount' => Money::show($payment->amount_paid_paisa)]));
            }

            $corrected = (string) $this->input('txn_id_corrected', '');

            if ($corrected !== '' && $corrected !== $payment->txn_id && SellerPayments::txnUsed($payment->method, $corrected)) {
                $validator->errors()->add('txn_id_corrected', __('sms_payments.msg.txn_used'));
            }
        }];
    }

    public function messages(): array
    {
        return ['txn_id_corrected.regex' => __('sms_payments.msg.txn_admin_format')];
    }

    public function attributes(): array
    {
        return [
            'amount_received' => __('sms_payments.amount_received'), 'note' => __('invoice_payments.fields.note'),
            'txn_id_corrected' => __('sms_payments.txn_id_corrected'), 'reject_reason' => __('sms_payments.reject_reason'),
        ];
    }
}
