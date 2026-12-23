<?php

namespace App\Modules\SalonCommission\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M42.04 Commission given to one person. Added by hand (batch 26). */
class CommissionPaymentRequest extends FormRequest
{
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
        return [
            'form_key' => ['required', 'uuid'],
            'staff_id' => ['required', 'uuid', Rule::exists('salon_staff', 'id')->where('business_id', CurrentBusiness::id())],
            'amount' => ['required', ...FieldRules::money()],
            'account_id' => ['required', ...FieldRules::oneOf(array_keys(MoneyAccounts::options()))],
            'day' => ['required', ...FieldRules::businessDate()],
            'note' => ['nullable', ...FieldRules::shortText(200)],
        ];
    }

    public function attributes(): array
    {
        return (array) __('salon_commission.fields');
    }
}
