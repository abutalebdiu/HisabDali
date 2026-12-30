<?php

namespace App\Modules\ServiceMembers\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\ServiceMembers\Models\ServiceMembership;
use App\Modules\SmsPurchases\Support\SmsOrders;
use App\Modules\SmsPurchases\Support\SmsPurchaseSettings as S;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/** M81.16 The finance admin's answer: what really came (another sum needs a note), why not, why a membership ends, or the number of the money given back. On the pattern of AdOrderDecisionRequest. Added by hand (batch 48). */
class MemberDecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    private function step(): string
    {
        return str_replace('admin.service_members.', '', (string) $this->route()?->getName());
    }

    protected function numericFields(): array
    {
        return ['amount_received'];
    }

    protected function textFields(): array
    {
        return ['note', 'reject_reason', 'reference', 'end_reason'];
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
            'end' => ['end_reason' => ['required', ...$text], 'seen' => ['required', 'integer', 'min:1']],
            default => ['reference' => ['required', ...$text]],
        };
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->step() !== 'approve' || $validator->errors()->isNotEmpty() || $this->filled('note')) {
                return;
            }

            $order = ServiceMembership::query()->findOrFail((string) $this->route('membership'));

            if (Money::toPaisa((string) $this->input('amount_received')) !== $order->total_paisa) {
                $validator->errors()->add('note', __('service_members.errors.note_needed', ['amount' => $order->totalText()]));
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
            'amount_received' => __('sms_payments.amount_received'), 'note' => __('invoice_payments.fields.note'), 'txn_id_corrected' => __('sms_payments.txn_id_corrected'), 'reject_reason' => __('sms_payments.reject_reason'),
            'reference' => __('service_members.admin.reference'), 'end_reason' => __('service_members.admin.end_reason'),
        ];
    }
}
