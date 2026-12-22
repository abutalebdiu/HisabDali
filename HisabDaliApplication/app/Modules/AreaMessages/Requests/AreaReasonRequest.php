<?php

namespace App\Modules\AreaMessages\Requests;

use App\Http\Requests\FormRequest;

/** M22.05 Why a message goes back, is stopped or called off. Added by hand (batch 18). */
class AreaReasonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:3', 'max:200']];
    }

    public function attributes(): array
    {
        return ['reason' => __('area_messages.fields.reason')];
    }
}
