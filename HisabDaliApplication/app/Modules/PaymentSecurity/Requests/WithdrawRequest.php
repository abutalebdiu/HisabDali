<?php

namespace App\Modules\PaymentSecurity\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M26.09 Why a signature is taken back. Added by hand (batch 16). */
class WithdrawRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['withdraw_note'];
    }

    public function rules(): array
    {
        return ['withdraw_note' => ['required', ...FieldRules::shortText(300), 'min:3']];
    }

    public function attributes(): array
    {
        return ['withdraw_note' => __('payment_security.fields.withdraw_note')];
    }
}
