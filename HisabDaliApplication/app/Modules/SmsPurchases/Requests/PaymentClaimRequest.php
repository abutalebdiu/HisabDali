<?php

namespace App\Modules\SmsPurchases\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\SmsPurchases\Models\SmsOrder;
use App\Modules\SmsPurchases\Support\SmsOrders;
use App\Modules\SmsPurchases\Support\SmsPurchaseSettings as S;
use App\Rules\BdMobile;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

/**
 * M32.04 The business's payment details for one SMS order (SRS §7.11
 * "Business side"). Added by hand.
 *
 *  - method: bkash, nagad or bank;
 *  - sender_account: a mobile (BR-TXT-04) for bKash and Nagad; 6 to 20
 *    digits for bank, after digit conversion;
 *  - txn_id: Bangla digits to English, spaces out, capitals; bKash exactly
 *    10 letters and digits, Nagad 8, bank 4 to 30 letters, digits and "-"
 *    (OI-182, MSG-M32.04-03); not used before with this method on the
 *    platform (MSG-M32.04-01);
 *  - amount_paid: money; paid_on: not after today, not more than 1 day
 *    before the order was made; screenshot: one optional image;
 *  - the order must still be awaiting payment with no claim waiting.
 */
class PaymentClaimRequest extends FormRequest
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
                /** @var SmsOrder $order */
                $order = $this->route('smsOrder');

                if (! $order->canClaim()) {
                    $validator->errors()->add('order', __('sms_purchases.msg.no_claim_now'));

                    return;
                }

                $method = (string) $this->input('method');
                $txn = (string) $this->input('txn_id');

                if (! $validator->errors()->has('method') && ! $validator->errors()->has('txn_id')) {
                    $pattern = (string) S::get('txn_patterns.'.$method);

                    if ($pattern !== '' && ! preg_match($pattern, $txn)) {
                        $validator->errors()->add('txn_id', __('sms_payments.msg.txn_format', [
                            'method' => __('sms_payments.options.method.'.$method),
                            'length' => \App\Support\Display::number((string) S::get('txn_lengths.'.$method)),
                        ]));
                    } elseif (SmsOrders::txnUsed($method, $txn)) {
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

    /** The values for SmsOrders::claim, the amount in paisa. */
    public function claimData(): array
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
