<?php

namespace App\Modules\TailorWork\Requests;

use App\Http\Requests\FormRequest;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M62.03 Which pieces are handed over, and money taken with it. Added by hand (batch 37). */
class DeliverRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['paid'];
    }

    public function rules(): array
    {
        return [
            'form_key' => ['required', 'uuid'], 'pieces' => ['nullable', 'array', 'max:200'], 'pieces.*' => ['uuid'], 'paid' => ['nullable', ...FieldRules::moneyOrZero(), 'max:9999999.99'], 'override_reason' => ['nullable', ...FieldRules::shortText(200)],
            'account_id' => ['nullable', 'uuid', Rule::exists('accounts', 'id')->where('business_id', CurrentBusiness::id())->where('is_payment_account', true)->where('status', 'active')],
        ];
    }

    public function attributes(): array
    {
        return (array) __('tailor_orders.fields');
    }
}
