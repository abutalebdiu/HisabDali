<?php

namespace App\Modules\RecurringBills\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Documents\Requests\TakesRecordPhotos;
use App\Modules\Documents\Support\RecordPhotos;
use App\Modules\RecurringBills\Support\BillSettings;
use App\Modules\Stock\Support\Num;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Validation for M13.13 Mark a bill paid (PG-A71) and Post the bill
 * (a payable run with a variable amount). Added by hand. The run comes
 * from the URL (run_id of the SRS); "paid twice" (run_status) and "at
 * most what is still due" are checked by Bills::pay under the row lock.
 * Batch 50: photos or a PDF of the bill.
 */
class RunPaymentRequest extends FormRequest
{
    use TakesRecordPhotos;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['amount'];
    }

    protected function textFields(): array
    {
        return ['note'];
    }

    public function rules(): array
    {
        $business = CurrentBusiness::id();
        $postOnly = $this->routeIs('panel.recurring_bills.runs.post_bill');

        return $postOnly ? [
            'amount' => ['required', ...FieldRules::money()],
        ] : [
            'amount' => ['required', ...FieldRules::money()],
            'paid_on' => ['required', ...FieldRules::businessDate()],
            'payment_account_id' => ['required', 'uuid', Rule::exists('accounts', 'id')->where('business_id', $business)
                ->where('status', 'active')->where('is_payment_account', true)->where('is_hidden', false)],
            'note' => ['nullable', ...FieldRules::shortText((int) BillSettings::get('note_max'))],
            ...$this->recordPhotoRules(RecordPhotos::BILL_RUN),
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $run = $this->route('run');

            if ($v->errors()->isEmpty() && $run && $this->filled('paid_on') && $this->input('paid_on') < $run->firstPayDay()) {
                $v->errors()->add('paid_on', __('validation.not_before_field', [
                    'attribute' => __('recurring_bills.pay.paid_on'), 'date' => \App\Support\Display::date(\Carbon\CarbonImmutable::parse($run->firstPayDay())),
                ]));
            }
        });
    }

    public function messages(): array
    {
        return $this->recordPhotoMessages(RecordPhotos::BILL_RUN);
    }

    public function attributes(): array
    {
        return [
            'amount' => __('recurring_bills.pay.amount'),
            'paid_on' => __('recurring_bills.pay.paid_on'),
            'payment_account_id' => __('recurring_bills.pay.payment_account_id'),
            'note' => __('recurring_bills.pay.note'),
        ];
    }

    /** The data Bills::pay takes, in paisa. */
    public function serviceData(): array
    {
        $v = $this->validated();

        return [
            'amount_paisa' => Num::parse((string) $v['amount'], 2),
            'paid_on' => $v['paid_on'] ?? null,
            'payment_account_id' => $v['payment_account_id'] ?? null,
            'note' => $v['note'] ?? null,
        ];
    }
}
