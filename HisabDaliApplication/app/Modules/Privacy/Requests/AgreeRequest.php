<?php

namespace App\Modules\Privacy\Requests;

use App\Http\Requests\FormRequest;

/**
 * M26.04 Re-consent (PG-A05 in re-consent mode, on "আমার সম্মতি"). Added by
 * hand. One box, not ticked in advance: MSG-M26.04-02 "আমি শর্ত ও গোপনীয়তা
 * নীতি পড়েছি এবং রাজি আছি".
 */
class AgreeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'accept' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return ['accept.accepted' => __('consents.msg.accept_needed')];
    }

    public function attributes(): array
    {
        return ['accept' => __('consents.accept_label')];
    }
}
