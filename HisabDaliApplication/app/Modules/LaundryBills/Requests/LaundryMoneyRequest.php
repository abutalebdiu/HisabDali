<?php

namespace App\Modules\LaundryBills\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\SalonPackages\Requests\Concerns\PaysNow;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/** M43.05 The money of an order: its bill, an advance, or what is due on it. Every sum is worked out again by Bills. Added by hand (batch 27). */
class LaundryMoneyRequest extends FormRequest
{
    use PaysNow;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['bill_discount_value', 'payments.*.amount'];
    }

    protected function mobileFields(): array
    {
        return ['new_mobile'];
    }

    protected function textFields(): array
    {
        return ['new_name', 'notes', 'override_reason'];
    }

    public function rules(): array
    {
        return [
            'form_key' => ['required', 'uuid'],
            'outlet_id' => ['nullable', 'uuid'],
            'new_name' => ['nullable', ...FieldRules::shortText(100)],
            'new_mobile' => ['nullable', ...FieldRules::mobile()],
            'bill_discount_type' => ['nullable', ...FieldRules::oneOf(['amount', 'percent'])],
            'bill_discount_value' => ['nullable', ...FieldRules::moneyOrZero()],
            'notes' => ['nullable', ...FieldRules::shortText(200)],
        ] + $this->payRules();
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            if ($this->input('bill_discount_type') === 'percent' && (float) $this->input('bill_discount_value') > 100) {
                $v->errors()->add('bill_discount_value', __('laundry_bills.errors.percent'));
            }
        });
    }

    public function attributes(): array
    {
        return ['new_name' => __('laundry_bills.form.name'), 'new_mobile' => __('laundry_bills.form.mobile'), 'bill_discount_value' => __('laundry_bills.form.discount'), 'notes' => __('laundry_bills.form.notes'),
            'payments.*.account_id' => __('laundry_bills.form.account'), 'payments.*.amount' => __('laundry_bills.form.sum')] + $this->payNames();
    }

    /** @return list<array{account_id: string, amount: ?string}> */
    public function payments(): array
    {
        return $this->pay()['payments'];
    }

    /** @return array<string, mixed> the $data of Bills */
    public function details(): array
    {
        $pay = $this->pay();
        unset($pay['payments']);

        return array_intersect_key($this->validated(), array_flip(['form_key', 'outlet_id', 'new_name', 'new_mobile', 'bill_discount_type', 'bill_discount_value', 'notes'])) + $pay;
    }
}
