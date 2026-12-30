<?php

namespace App\Modules\Policies\Requests;

use App\Http\Requests\FormRequest;
use App\Support\Display;
use App\Support\FieldRules;

/** M24.04 Which lawyer looked at a version, and on which day (batch 49): the admin types both. Added by hand. */
class LawyerRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The route asks for the key of the one who publishes.
        return true;
    }

    protected function textFields(): array
    {
        return ['lawyer_name'];
    }

    public function rules(): array
    {
        return [
            'lawyer_name' => ['required', 'min:3', ...FieldRules::shortText(120)],
            'lawyer_on' => ['required', 'date_format:Y-m-d', 'after:2020-01-01', 'before_or_equal:'.now('Asia/Dhaka')->toDateString()],
        ];
    }

    public function messages(): array
    {
        return ['lawyer_on.before_or_equal' => __('policies.lawyer.not_later', ['date' => Display::date(now('Asia/Dhaka'))])];
    }

    public function attributes(): array
    {
        return ['lawyer_name' => __('policies.lawyer.name'), 'lawyer_on' => __('policies.lawyer.on')];
    }
}
