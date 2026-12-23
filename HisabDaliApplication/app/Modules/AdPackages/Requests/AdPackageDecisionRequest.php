<?php

namespace App\Modules\AdPackages\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\AdPackages\Models\AdPackageOrder;
use App\Modules\Ledger\Support\Money;
use App\Modules\SmsPurchases\Support\SmsOrders;
use App\Modules\SmsPurchases\Support\SmsPurchaseSettings as S;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/** M80.12 The finance admin's answer: what really came (another sum needs a note), why not, why a package or the words of a shop are taken away, the number of the money given back, or why none is. Added by hand (batch 22), like AdOrderDecisionRequest. */
class AdPackageDecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    private function step(): string
    {
        return str_replace('admin.ad_package_orders.', '', (string) $this->route()?->getName());
    }

    protected function numericFields(): array
    {
        return ['amount_received'];
    }

    protected function textFields(): array
    {
        return ['note', 'reject_reason', 'revoke_reason', 'words_reason', 'reference', 'waive_reason'];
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
            'revoke' => ['revoke_reason' => ['required', ...$text]],
            'words' => ['words_reason' => ['required', ...$text]],
            'give_back' => ['reference' => ['required', ...$text]],
            default => ['waive_reason' => ['required', ...$text]],
        };
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->step() !== 'approve' || $validator->errors()->isNotEmpty() || $this->filled('note')) {
                return;
            }

            $order = AdPackageOrder::query()->findOrFail((string) $this->route('order'));

            if (Money::toPaisa((string) $this->input('amount_received')) !== $order->total_paisa) {
                $validator->errors()->add('note', __('ad_boosts.errors.note_needed', ['amount' => $order->totalText()]));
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
            'reference' => __('ad_boosts.admin.reference'), 'waive_reason' => __('ad_boosts.admin.waive_reason'), 'revoke_reason' => __('ad_package.admin.revoke_reason'), 'words_reason' => __('ad_package.admin.words_reason'),
        ];
    }
}
