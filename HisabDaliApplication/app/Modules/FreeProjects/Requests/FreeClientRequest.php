<?php

namespace App\Modules\FreeProjects\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\FreeProjects\Support\Fx;
use App\Support\FieldRules;

/** M47.01 A client. Added by hand (batch 29). */
class FreeClientRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked on the route (permission middleware).
        return true;
    }

    protected function mobileFields(): array
    {
        return ['client_mobile'];
    }

    protected function textFields(): array
    {
        return ['client_name', 'country', 'phone', 'bill_address', 'tax_no', 'notes'];
    }

    public function rules(): array
    {
        return [
            'client_name' => ['required', 'min:2', ...FieldRules::shortText(100)],
            'client_mobile' => ['nullable', ...FieldRules::mobile()],
            'email' => ['nullable', 'email', 'max:150'],
            'country' => ['nullable', ...FieldRules::shortText(60)],
            'currency' => ['required', ...FieldRules::oneOf(array_keys(Fx::currencies()))],
            // A number of another country: digits, spaces, + - ( ) and an extension.
            'phone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9০-৯+()\-\s.x]{5,40}$/u'],
            'bill_address' => ['nullable', ...FieldRules::shortText(300)],
            'tax_no' => ['nullable', ...FieldRules::shortText(60)],
            'paper_lang' => ['nullable', ...FieldRules::oneOf(['bn', 'en'])],
            'notes' => ['nullable', ...FieldRules::shortText(1000)],
            'same_person' => ['nullable', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return (array) __('free_projects.clients.fields');
    }
}
