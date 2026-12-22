<?php

namespace App\Modules\AiCredits\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\AiCredits\Models\AiCreditPayment;
use App\Modules\AiCredits\Support\AiCreditOrders;
use App\Modules\Ledger\Support\Money;
use App\Modules\SmsPurchases\Support\SmsOrders;
use App\Modules\SmsPurchases\Support\SmsPurchaseSettings as S;
use App\Modules\PlatformPay\Support\Txns;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/**
 * M32.07 The admin's decision on an AI credit payment. Added by hand; the
 * same rules as the SMS payment check (SRS §7.11 "Admin side"). Approve: the
 * amount received equals the total, or "less or more" is ticked with a note;
 * a corrected transaction ID must be free. Reject: a reason the owner sees.
 */
class AiCreditDecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function action(): string
    {
        return (string) str($this->route()?->getName())->afterLast('.');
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

        if ($this->action() === 'approve') {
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

        if ($this->action() === 'reject') {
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
                /** @var AiCreditPayment $payment */
                $payment = $this->route('aiCreditPayment');
                $order = $payment->order;

                if (! $payment->isPending() || ! $order || ! $order->isAwaiting()) {
                    $validator->errors()->add('status', __('ai_credit_payments.msg.not_pending'));

                    return;
                }

                if ($this->action() !== 'approve' || $validator->errors()->isNotEmpty()) {
                    return;
                }

                if (! $this->boolean('amount_mismatch') && Money::toPaisa((string) $this->input('amount_received')) !== (int) $order->total_paisa) {
                    $validator->errors()->add('amount_received', __('sms_payments.msg.amount_not_total', ['total' => $order->totalText()]));
                }

                $corrected = (string) $this->input('txn_id_corrected', '');
                if ($corrected !== '' && $corrected !== $payment->txn_id && AiCreditOrders::txnUsed($payment->method, $corrected, $payment->getKey())) {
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
