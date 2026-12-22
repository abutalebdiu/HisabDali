<?php

namespace App\Modules\Featured\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Featured\Models\FeaturedListing;
use App\Modules\Ledger\Support\Money;
use App\Modules\SmsPurchases\Support\SmsOrders;
use App\Modules\SmsPurchases\Support\SmsPurchaseSettings as S;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/** M21.03 The admin's answer: what really came (another sum needs a note), why not, or why it is stopped. Added by hand (batch 18), like BigFeeDecisionRequest. */
class FeaturedDecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    private function step(): string
    {
        return str_replace('admin.featured.', '', (string) $this->route()?->getName());
    }

    protected function numericFields(): array
    {
        return ['amount_received'];
    }

    protected function textFields(): array
    {
        return ['note', 'reject_reason', 'stop_reason'];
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

        return match ($this->step()) {
            'approve' => ['amount_received' => ['required', ...FieldRules::money()], 'note' => ['nullable', ...$text], 'txn_id_corrected' => ['nullable', 'string', 'regex:'.S::get('txn_admin_pattern')]],
            'reject' => ['reject_reason' => ['required', ...$text]],
            default => ['stop_reason' => ['required', ...$text]],
        };
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            /** @var FeaturedListing $row */
            $row = $this->route('featuredListing');

            if ($this->step() === 'approve' && $validator->errors()->isEmpty() && ! $this->filled('note') && Money::toPaisa((string) $this->input('amount_received')) !== $row->fee_paisa) {
                $validator->errors()->add('note', __('featured.errors.note_needed', ['amount' => Money::show($row->fee_paisa)]));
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
            'amount_received' => __('sms_payments.amount_received'), 'note' => __('invoice_payments.fields.note'), 'txn_id_corrected' => __('sms_payments.txn_id_corrected'),
            'reject_reason' => __('sms_payments.reject_reason'), 'stop_reason' => __('featured.admin.stop_reason'),
        ];
    }
}
