<?php

namespace App\Modules\SmsPurchases\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\SmsPurchases\Models\PaymentClaim;
use App\Modules\SmsPurchases\Support\SmsOrders;
use App\Modules\SmsPurchases\Support\SmsPurchaseSettings as S;
use App\Modules\PlatformPay\Support\Txns;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/**
 * The admin's decision on a payment claim (SRS §7.11 "Admin side"). Added
 * by hand. Which decision is read from the route name.
 *
 *  - approve: amount_received (money) must equal the order total, unless
 *    "কম বা বেশি পাওয়া গেছে" (amount_mismatch) is ticked with a note of 3
 *    to 200 characters; txn_id_corrected (optional, BR-M32.04-03) is the
 *    ID typed from the provider statement, 4 to 30 letters, digits and "-",
 *    not used on another claim of the same method;
 *  - reject: reject_reason 3 to 200 characters.
 * Only a waiting claim of an order still awaiting payment can be decided.
 */
class PaymentDecisionRequest extends FormRequest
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
                /** @var PaymentClaim $claim */
                $claim = $this->route('paymentClaim');
                $order = $claim->order;

                if (! $claim->isPending() || ! $order || ! $order->isAwaiting()) {
                    $validator->errors()->add('status', __('sms_payments.msg.not_pending'));

                    return;
                }

                if ($this->action() !== 'approve' || $validator->errors()->isNotEmpty()) {
                    return;
                }

                if (! $this->boolean('amount_mismatch') && Money::toPaisa((string) $this->input('amount_received')) !== (int) $order->total_paisa) {
                    $validator->errors()->add('amount_received', __('sms_payments.msg.amount_not_total', ['total' => $order->totalText()]));
                }

                $corrected = (string) $this->input('txn_id_corrected', '');
                if ($corrected !== '' && $corrected !== $claim->txn_id && SmsOrders::txnUsed($claim->method, $corrected, $claim->getKey())) {
                    $validator->errors()->add('txn_id_corrected', __('sms_payments.msg.txn_used'));
                } elseif ($online = Txns::online($corrected !== '' ? $corrected : (string) $claim->txn_id)) {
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
