<?php

namespace App\Modules\AiCredits\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\AiCredits\Models\AiCreditOrder;
use App\Modules\AiCredits\Support\AiCreditOrders;
use App\Modules\Ledger\Support\Money;
use App\Modules\SmsPurchases\Support\SmsOrders;
use App\Modules\SmsPurchases\Support\SmsPurchaseSettings as S;
use App\Rules\BdMobile;
use App\Support\BanglaInput;
use App\Support\Display;
use App\Support\FieldRules;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

/**
 * M32.07 The business's payment details for one AI credit order. Generated
 * by "php artisan hisab:crud ai_credit_payments", then hand-edited: the rules
 * for the method, the sender account, the transaction ID and the date are
 * those of the SMS payments (PaymentClaimRequest, SRS §7.11, OI-182); an ID
 * already used for SMS, a fee or AI credit is refused; the order must still
 * be waiting with no payment being checked.
 */
class AiCreditPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['amount_paid'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        $method = (string) $this->input('method');
        $account = $this->input('sender_account');

        if (is_string($account)) {
            $this->merge(['sender_account' => in_array($method, ['bkash', 'nagad'], true)
                ? BanglaInput::mobile($account)
                : preg_replace('/[\s\-]+/', '', (string) BanglaInput::digits($account))]);
        }

        if ($this->has('txn_id')) {
            $this->merge(['txn_id' => SmsOrders::cleanTxn($this->input('txn_id'))]);
        }

        if (is_string($this->input('paid_on'))) {
            $this->merge(['paid_on' => BanglaInput::digits($this->input('paid_on'))]);
        }
    }

    public function rules(): array
    {
        $method = (string) $this->input('method');
        $account = in_array($method, ['bkash', 'nagad'], true)
            ? ['required', 'string', new BdMobile]
            : ['required', 'string', 'regex:/^\d{'.S::get('bank_account_min').','.S::get('bank_account_max').'}$/'];

        return [
            'method' => ['required', ...FieldRules::oneOf(S::methods())],
            'sender_account' => $account,
            'txn_id' => ['required', 'string', 'max:30'],
            'amount_paid' => ['required', ...FieldRules::money()],
            'paid_on' => ['required', ...FieldRules::businessDate()],
            'screenshot' => ['nullable', 'file', 'mimes:'.implode(',', (array) S::get('screenshot_mimes')), 'max:'.S::get('screenshot_max_kb')],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                /** @var AiCreditOrder $order */
                $order = $this->route('aiCreditOrder');

                if (! $order->canPay()) {
                    $validator->errors()->add('order', __('ai_credits.msg.no_payment_now'));

                    return;
                }

                $method = (string) $this->input('method');
                $txn = (string) $this->input('txn_id');

                if (! $validator->errors()->has('method') && ! $validator->errors()->has('txn_id')) {
                    $pattern = (string) S::get('txn_patterns.'.$method);

                    if ($pattern !== '' && ! preg_match($pattern, $txn)) {
                        $validator->errors()->add('txn_id', __('sms_payments.msg.txn_format', [
                            'method' => __('sms_payments.options.method.'.$method),
                            'length' => Display::number((string) S::get('txn_lengths.'.$method)),
                        ]));
                    } elseif (AiCreditOrders::txnUsed($method, $txn)) {
                        $validator->errors()->add('txn_id', __('sms_payments.msg.txn_used'));
                    }
                }

                if (! $validator->errors()->has('paid_on')) {
                    $earliest = $order->created_at->copy()->timezone('Asia/Dhaka')->startOfDay()->subDays((int) S::get('paid_before_order_days'));

                    if (Carbon::parse((string) $this->input('paid_on'), 'Asia/Dhaka')->lt($earliest)) {
                        $validator->errors()->add('paid_on', __('sms_purchases.msg.paid_too_early'));
                    }
                }
            },
        ];
    }

    /** The values for AiCreditOrders::pay, the amount in paisa. */
    public function paymentData(): array
    {
        $data = $this->validated();

        return [
            'method' => $data['method'],
            'sender_account' => $data['sender_account'],
            'txn_id' => $data['txn_id'],
            'amount_paid_paisa' => Money::toPaisa((string) $data['amount_paid']),
            'paid_on' => $data['paid_on'],
        ];
    }

    public function messages(): array
    {
        return [
            'sender_account.regex' => __('sms_purchases.msg.bank_account'),
        ];
    }

    public function attributes(): array
    {
        return [
            'method' => __('sms_payments.fields.method'),
            'sender_account' => __('sms_payments.fields.sender_account'),
            'txn_id' => __('sms_payments.fields.txn_id'),
            'amount_paid' => __('sms_payments.fields.amount_paid'),
            'paid_on' => __('sms_payments.fields.paid_on'),
            'screenshot' => __('sms_payments.fields.screenshot'),
        ];
    }
}
