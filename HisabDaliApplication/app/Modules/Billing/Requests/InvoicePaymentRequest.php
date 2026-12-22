<?php

namespace App\Modules\Billing\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Billing\Models\PlatformInvoice;
use App\Modules\Billing\Support\BillingSettings;
use App\Modules\Billing\Support\InvoicePayments;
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
 * M32.03 How an invoice was paid: sent by the owner from the panel, or
 * recorded by the admin for money already received (route name admin.*).
 * Added by hand in place of the generated form. The rules for the method,
 * the sender account and the transaction ID are those of the SMS payments
 * (SRS §7.11, OI-182).
 *
 *  - admin: also "cash" (the receipt number is optional; the invoice number
 *    is used when it is empty), the sender account is optional, and an
 *    amount that is not the total needs a note;
 *  - the invoice must be unpaid with no payment waiting.
 */
class InvoicePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The permission is checked on the route; an owner may only pay an invoice made out to them.
        abort_unless($this->byAdmin() || $this->invoice()->belongsToOwner($this->user()?->getKey()), 404);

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

        $method = (string) $this->input('method');
        $account = $this->input('sender_account');

        if (is_string($account)) {
            $this->merge(['sender_account' => in_array($method, ['bkash', 'nagad'], true)
                ? BanglaInput::mobile($account)
                : preg_replace('/[\s\-]+/', '', (string) BanglaInput::digits($account))]);
        }

        $txn = SmsOrders::cleanTxn((string) $this->input('txn_id', ''));

        if ($txn === '' && $this->byAdmin() && $method === 'cash') {
            $txn = (string) $this->invoice()->number;
        }

        $this->merge(['txn_id' => $txn]);

        if (is_string($this->input('paid_on'))) {
            $this->merge(['paid_on' => BanglaInput::digits($this->input('paid_on'))]);
        }
    }

    public function rules(): array
    {
        $method = (string) $this->input('method');
        $needed = $this->byAdmin() ? 'nullable' : 'required';

        return [
            'method' => ['required', ...FieldRules::oneOf($this->methods())],
            'sender_account' => in_array($method, ['bkash', 'nagad'], true)
                ? [$needed, 'string', new BdMobile]
                : [$needed, 'string', 'regex:/^\d{'.S::get('bank_account_min').','.S::get('bank_account_max').'}$/'],
            'txn_id' => ['required', 'string', 'max:30'],
            'amount_paid' => ['required', ...FieldRules::money()],
            'paid_on' => ['required', ...FieldRules::businessDate()],
            'screenshot' => ['nullable', 'file', 'mimes:'.implode(',', (array) S::get('screenshot_mimes')), 'max:'.S::get('screenshot_max_kb')],
            'note' => ['nullable', 'string', 'min:'.S::get('reason_min'), 'max:'.S::get('reason_max')],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $invoice = $this->invoice();

                if (! $invoice->canPay()) {
                    $validator->errors()->add('invoice', __('invoice_payments.msg.no_payment_now'));

                    return;
                }

                $method = (string) $this->input('method');
                $txn = (string) $this->input('txn_id');

                if (! $validator->errors()->has('method') && ! $validator->errors()->has('txn_id')) {
                    $pattern = $this->byAdmin() ? (string) S::get('txn_admin_pattern') : (string) S::get('txn_patterns.'.$method);

                    if ($pattern !== '' && ! preg_match($pattern, $txn)) {
                        $validator->errors()->add('txn_id', $this->byAdmin() ? __('sms_payments.msg.txn_admin_format') : __('sms_payments.msg.txn_format', [
                            'method' => __('invoice_payments.options.method.'.$method),
                            'length' => Display::number((string) S::get('txn_lengths.'.$method)),
                        ]));
                    } elseif (InvoicePayments::txnUsed($method, $txn)) {
                        $validator->errors()->add('txn_id', __('sms_payments.msg.txn_used'));
                    }
                }

                if (! $validator->errors()->has('paid_on')) {
                    $earliest = Carbon::parse($invoice->issued_on->toDateString(), 'Asia/Dhaka')->subDays((int) S::get('paid_before_order_days'));

                    if (Carbon::parse((string) $this->input('paid_on'), 'Asia/Dhaka')->lt($earliest)) {
                        $validator->errors()->add('paid_on', __('invoice_payments.msg.paid_too_early'));
                    }
                }

                if ($this->byAdmin() && ! $validator->errors()->has('amount_paid') && ! $this->filled('note')
                    && Money::toPaisa((string) $this->input('amount_paid')) !== (int) $invoice->total_paisa) {
                    $validator->errors()->add('note', __('invoice_payments.msg.note_needed', ['total' => $invoice->totalText()]));
                }
            },
        ];
    }

    /** @return list<string> */
    private function methods(): array
    {
        return $this->byAdmin() ? array_values((array) BillingSettings::get('admin_methods')) : S::methods();
    }

    private function invoice(): PlatformInvoice
    {
        return $this->route('platformInvoice');
    }

    /** @return array{method: string, sender_account: ?string, txn_id: string, amount_paid_paisa: int, paid_on: string} */
    public function paymentData(): array
    {
        $data = $this->validated();

        return [
            'method' => $data['method'],
            'sender_account' => $data['sender_account'] ?? null,
            'txn_id' => $data['txn_id'],
            'amount_paid_paisa' => Money::toPaisa((string) $data['amount_paid']),
            'paid_on' => $data['paid_on'],
        ];
    }

    public function messages(): array
    {
        return ['sender_account.regex' => __('sms_purchases.msg.bank_account')];
    }

    public function attributes(): array
    {
        return [
            'method' => __('invoice_payments.fields.method'),
            'sender_account' => __('invoice_payments.fields.sender_account'),
            'txn_id' => __('invoice_payments.fields.txn_id'),
            'amount_paid' => __('invoice_payments.fields.amount_paid'),
            'paid_on' => __('invoice_payments.fields.paid_on'),
            'screenshot' => __('invoice_payments.fields.screenshot'),
            'note' => __('invoice_payments.fields.note'),
        ];
    }
}
