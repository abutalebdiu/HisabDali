<?php

namespace App\Modules\OrderReturns\Requests;

use App\Http\Requests\FormRequest;

/** M17.04 The seller takes it back; the note says how it should come. Added by hand (batch 13). */
class ReturnAgreeRequest extends FormRequest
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
        return ['note' => ['nullable', 'string', 'max:300']];
    }

    public function attributes(): array
    {
        return ['note' => __('order_return.agree_note')];
    }
}
