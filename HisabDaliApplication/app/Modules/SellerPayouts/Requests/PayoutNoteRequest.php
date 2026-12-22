<?php

namespace App\Modules\SellerPayouts\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M18.11 An admin's words why a payout is called off or an account refused. Added by hand (batch 16). */
class PayoutNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['note'];
    }

    public function rules(): array
    {
        return ['note' => ['required', ...FieldRules::shortText(200), 'min:3']];
    }

    public function attributes(): array
    {
        return ['note' => __('seller_payout.fields.note')];
    }
}
