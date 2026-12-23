<?php

namespace App\Modules\ServiceProviders\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ServiceProviders\Models\ProviderPaper;
use App\Support\FieldRules;

/** M81.10 Why a paper goes back; the provider reads it. Added by hand (batch 23). */
class ProviderRefuseRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may open this form is checked on the route (permission middleware).
        return true;
    }

    protected function textFields(): array
    {
        return ['note'];
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', ...FieldRules::oneOf(ProviderPaper::REASONS)],
            'note' => ['nullable', 'required_if:reason,other', ...FieldRules::shortText(500)],
        ];
    }

    public function attributes(): array
    {
        return (array) __('service_provider_checks.fields');
    }
}
