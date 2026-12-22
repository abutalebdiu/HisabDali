<?php

namespace App\Modules\Commission\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Billing\Support\BillingSettings;
use App\Modules\Commission\Support\SellerPayments;
use App\Modules\Ledger\Support\Money;
use App\Modules\SmsPurchases\Support\SmsOrders;
use App\Modules\SmsPurchases\Support\SmsPurchaseSettings as S;
use App\Rules\BdMobile;
use App\Support\BanglaInput;
use App\Support\Display;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/**
 * M18.09 How commission was paid: sent by the seller, or written down by the
 * admin for money already received (route name admin.*, cash too). The rules
 * for the method, the sender and the transaction ID are those of the monthly
 * fee and the SMS packs. Added by hand (batch 14).
 */
class SellerPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    private function byAdmin(): bool
    {
        return $this->routeIs('admin.*');
    }

    protected function numericFields(): array
    {
        return ['amount_paid'];
    }

    protected function textFields(): array
    {
        return ['note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $account = $this->input('sender_account');

        if (is_string($account)) {
            $this->merge(['sender_account' => in_array($this->input('method'), ['bkash', 'nagad'], true)
                ? BanglaInput::mobile($account) : preg_replace('/[\s\-]+/', '', (string) BanglaInput::digits($account))]);
        }

        $txn = SmsOrders::cleanTxn($this->input('txn_id', ''));

        // Cash has no ID of its own; the admin may leave it empty.
        if ($txn === '' && $this->byAdmin() && $this->input('method') === 'cash') {
            $txn = 'CASH-'.now('Asia/Dhaka')->format('ymd-His');
        }

        $this->merge(['txn_id' => $txn, 'paid_on' => BanglaInput::digits($this->input('paid_on'))]);
    }

    public function rules(): array
    {
        $needed = $this->byAdmin() ? 'nullable' : 'required';

        return [
            'method' => ['required', ...FieldRules::oneOf($this->byAdmin() ? array_values((array) BillingSettings::get('admin_methods')) : S::methods())],
            'sender_account' => in_array($this->input('method'), ['bkash', 'nagad'], true)
                ? [$needed, 'string', new BdMobile] : [$needed, 'string', 'regex:/^\d{'.S::get('bank_account_min').','.S::get('bank_account_max').'}$/'],
            'txn_id' => ['required', 'string', 'max:30'],
            'amount_paid' => ['required', ...FieldRules::money()],
            'paid_on' => ['required', ...FieldRules::businessDate()],
            'screenshot' => ['nullable', 'file', 'mimes:'.implode(',', (array) S::get('screenshot_mimes')), 'max:'.S::get('screenshot_max_kb')],
            'note' => ['nullable', 'string', 'min:'.S::get('reason_min'), 'max:'.S::get('reason_max')],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->has('method') || $validator->errors()->has('txn_id')) {
                return;
            }

            $method = (string) $this->input('method');
            $txn = (string) $this->input('txn_id');

            if (! preg_match((string) ($this->byAdmin() ? S::get('txn_admin_pattern') : S::get('txn_patterns.'.$method)), $txn)) {
                $validator->errors()->add('txn_id', $this->byAdmin() ? __('sms_payments.msg.txn_admin_format') : __('sms_payments.msg.txn_format', [
                    'method' => __('invoice_payments.options.method.'.$method), 'length' => Display::number((string) S::get('txn_lengths.'.$method)),
                ]));
            } elseif (SellerPayments::txnUsed($method, $txn)) {
                $validator->errors()->add('txn_id', __('sms_payments.msg.txn_used'));
            }
        }];
    }

    /** @return array{method: string, sender_account: ?string, txn_id: string, amount_paid_paisa: int, paid_on: string} */
    public function paymentData(): array
    {
        $data = $this->validated();

        return [
            'method' => $data['method'], 'sender_account' => $data['sender_account'] ?? null, 'txn_id' => $data['txn_id'],
            'amount_paid_paisa' => Money::toPaisa((string) $data['amount_paid']), 'paid_on' => $data['paid_on'],
        ];
    }

    public function messages(): array
    {
        return ['sender_account.regex' => __('sms_purchases.msg.bank_account')];
    }

    public function attributes(): array
    {
        return array_intersect_key(__('invoice_payments.fields'), array_flip(['method', 'sender_account', 'txn_id', 'amount_paid', 'paid_on', 'screenshot', 'note']));
    }
}
