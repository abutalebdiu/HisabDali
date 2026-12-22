<?php

namespace App\Modules\BigListings\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\SmsPurchases\Support\SmsOrders;
use App\Modules\SmsPurchases\Support\SmsPurchaseSettings as S;
use App\Rules\BdMobile;
use App\Support\BanglaInput;
use App\Support\Display;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/** M15.14 How the listing fee was sent. The rules for the method, the sender and the transaction ID are those of the other payments to HisabDali (SellerPaymentRequest). Added by hand (batch 17). */
class BigFeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $account = $this->input('sender_account');

        if (is_string($account)) {
            $this->merge(['sender_account' => in_array($this->input('method'), ['bkash', 'nagad'], true)
                ? BanglaInput::mobile($account) : preg_replace('/[\s\-]+/', '', (string) BanglaInput::digits($account))]);
        }

        $this->merge(['txn_id' => SmsOrders::cleanTxn($this->input('txn_id', '')), 'paid_on' => BanglaInput::digits($this->input('paid_on'))]);
    }

    public function rules(): array
    {
        return [
            'method' => ['required', ...FieldRules::oneOf(S::methods())],
            'sender_account' => in_array($this->input('method'), ['bkash', 'nagad'], true)
                ? ['required', 'string', new BdMobile] : ['required', 'string', 'regex:/^\d{'.S::get('bank_account_min').','.S::get('bank_account_max').'}$/'],
            'txn_id' => ['required', 'string', 'max:30'],
            'paid_on' => ['required', ...FieldRules::businessDate()],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->has('method') || $validator->errors()->has('txn_id')) {
                return;
            }

            $method = (string) $this->input('method');

            if (! preg_match((string) S::get('txn_patterns.'.$method), (string) $this->input('txn_id'))) {
                $validator->errors()->add('txn_id', __('sms_payments.msg.txn_format', [
                    'method' => __('invoice_payments.options.method.'.$method), 'length' => Display::number((string) S::get('txn_lengths.'.$method)),
                ]));
            } elseif (SmsOrders::txnUsed($method, (string) $this->input('txn_id'))) {
                $validator->errors()->add('txn_id', __('sms_payments.msg.txn_used'));
            }
        }];
    }

    public function messages(): array
    {
        return ['sender_account.regex' => __('sms_purchases.msg.bank_account')];
    }

    public function attributes(): array
    {
        return array_intersect_key(__('invoice_payments.fields'), array_flip(['method', 'sender_account', 'txn_id', 'paid_on']));
    }
}
