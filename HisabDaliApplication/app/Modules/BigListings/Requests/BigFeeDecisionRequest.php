<?php

namespace App\Modules\BigListings\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\BigListings\Models\BigListingFee;
use App\Modules\Ledger\Support\Money;
use App\Modules\SmsPurchases\Support\SmsOrders;
use App\Modules\SmsPurchases\Support\SmsPurchaseSettings as S;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/** M15.14 The admin's answer to a listing fee: what really came (another sum needs a note), or why not. Added by hand (batch 17). */
class BigFeeDecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    private function approving(): bool
    {
        return $this->routeIs('admin.big_listing_fees.approve');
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
            /** @var BigListingFee $fee */
            $fee = $this->route('bigListingFee');

            if ($this->approving() && $validator->errors()->isEmpty() && ! $this->filled('note') && Money::toPaisa((string) $this->input('amount_received')) !== (int) $fee->fee_paisa) {
                $validator->errors()->add('note', __('big_listings.errors.note_needed', ['amount' => Money::show($fee->fee_paisa)]));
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
