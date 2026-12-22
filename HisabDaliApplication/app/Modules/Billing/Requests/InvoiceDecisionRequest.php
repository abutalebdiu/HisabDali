<?php

namespace App\Modules\Billing\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Billing\Models\InvoicePayment;
use App\Modules\Billing\Support\InvoicePayments;
use App\Modules\Ledger\Support\Money;
use App\Modules\SmsPurchases\Support\SmsOrders;
use App\Modules\SmsPurchases\Support\SmsPurchaseSettings as S;
use App\Modules\PlatformPay\Support\Txns;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/**
 * M32.03 The admin's decision on an invoice payment. Added by hand; the
 * same rules as the SMS payment check (SRS §7.11 "Admin side"). Approve:
 * the amount received equals the total, or "less or more" is ticked with a
 * note; a corrected transaction ID must be free. Reject: a reason.
 */
class InvoiceDecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    private function approving(): bool
    {
        return $this->routeIs('admin.invoice_payments.approve');
    }

    protected function numericFields(): array
    {
        return ['amount_received'];
    }

    protected function textFields(): array
    {
        return ['mismatch_note', 'reject_reason'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        if ($this->approving()) {
            $this->merge(['amount_mismatch' => $this->boolean('amount_mismatch')]);

            if ($this->filled('txn_id_corrected')) {
                $this->merge(['txn_id_corrected' => SmsOrders::cleanTxn($this->input('txn_id_corrected'))]);
            }
        }
    }

    public function rules(): array
    {
        $min = (int) S::get('reason_min');
        $max = (int) S::get('reason_max');

        if (! $this->approving()) {
            return ['reject_reason' => ['required', 'string', 'min:'.$min, 'max:'.$max]];
        }

        return [
            'amount_received' => ['required', ...FieldRules::money()],
            'amount_mismatch' => ['boolean'],
            'mismatch_note' => ['nullable', 'required_if:amount_mismatch,true', 'string', 'min:'.$min, 'max:'.$max],
            'txn_id_corrected' => ['nullable', 'string', 'regex:'.S::get('txn_admin_pattern')],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                /** @var InvoicePayment $payment */
                $payment = $this->route('invoicePayment');
                $invoice = $payment->invoice;

                if (! $payment->isPending() || ! $invoice || ! $invoice->isOpen()) {
                    $validator->errors()->add('status', __('invoice_payments.msg.not_pending'));

                    return;
                }

                if (! $this->approving() || $validator->errors()->isNotEmpty()) {
                    return;
                }

                if (! $this->boolean('amount_mismatch') && Money::toPaisa((string) $this->input('amount_received')) !== (int) $invoice->total_paisa) {
                    $validator->errors()->add('amount_received', __('invoice_payments.msg.amount_not_total', ['total' => $invoice->totalText()]));
                }

                $corrected = (string) $this->input('txn_id_corrected', '');
                if ($corrected !== '' && $corrected !== $payment->txn_id && InvoicePayments::txnUsed($payment->method, $corrected, $payment->getKey())) {
                    $validator->errors()->add('txn_id_corrected', __('sms_payments.msg.txn_used'));
                } elseif ($online = Txns::online($corrected !== '' ? $corrected : (string) $payment->txn_id)) {
                    // M32.05: that money came through a payment company for something else.
                    $validator->errors()->add('txn_id_corrected', __('platform_pay.errors.txn_online', ['number' => $online->number]));
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'mismatch_note.required_if' => __('sms_payments.msg.note_needed'),
            'txn_id_corrected.regex' => __('sms_payments.msg.txn_admin_format'),
        ];
    }

    public function attributes(): array
    {
        return [
            'amount_received' => __('sms_payments.amount_received'),
            'mismatch_note' => __('sms_payments.mismatch_note'),
            'txn_id_corrected' => __('sms_payments.txn_id_corrected'),
            'reject_reason' => __('sms_payments.reject_reason'),
        ];
    }
}
