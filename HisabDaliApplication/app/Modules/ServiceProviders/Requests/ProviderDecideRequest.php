<?php

namespace App\Modules\ServiceProviders\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ServiceProviders\Support\Providers;
use App\Support\FieldRules;

/** M81.02 What an admin decides about a provider; sending back and pausing need a reason, which the provider reads. Added by hand (batch 22). */
class ProviderDecideRequest extends FormRequest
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
        return [
            'decision' => ['required', ...FieldRules::oneOf(['let_in', 'refuse', 'pause', 'open'])],
            'reason' => ['nullable', 'required_if:decision,'.implode(',', Providers::WITH_REASON), 'min:5', ...FieldRules::shortText(500)],
        ];
    }

    public function messages(): array
    {
        return ['reason.required_if' => __('service_providers.errors.reason')];
    }

    public function attributes(): array
    {
        return ['decision' => __('service_providers.fields.decision'), 'reason' => __('service_providers.fields.reason')];
    }
}
