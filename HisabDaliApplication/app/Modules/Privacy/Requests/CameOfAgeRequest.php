<?php

namespace App\Modules\Privacy\Requests;

use App\Http\Requests\FormRequest;

/** M26.04 "I am 18 now": the statement and the own agreement, neither ticked beforehand. Added by hand (batch 49). */
class CameOfAgeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return ['am_18' => ['accepted'], 'accept_own' => ['accepted']];
    }

    public function messages(): array
    {
        return ['am_18.accepted' => __('consents.msg.am_18_needed'), 'accept_own.accepted' => __('consents.msg.accept_needed')];
    }

    public function attributes(): array
    {
        return ['am_18' => __('consents.age.am_18'), 'accept_own' => __('consents.accept_label')];
    }
}
