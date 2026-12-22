<?php

namespace App\Modules\AdChats\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\AdChats\Models\AdCall;
use App\Support\FieldRules;

/** M80.05 At what time of the day somebody wants to be called. Added by hand (batch 20). */
class AdCallRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['time' => ['required', ...FieldRules::oneOf(AdCall::TIMES)]];
    }

    public function attributes(): array
    {
        return ['time' => __('ad_chat.call.time')];
    }

    protected function getRedirectUrl(): string
    {
        return parent::getRedirectUrl().'#contact';
    }
}
