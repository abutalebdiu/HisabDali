<?php

namespace App\Modules\ServiceOffices\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ServiceOffices\Models\OfficePerson;
use App\Support\FieldRules;

/** M81.16 Somebody invited by mobile number, and what they may do. Added by hand (batch 48). */
class OfficePersonRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may do it is asked by the route or the page, and again under the lock.
        return true;
    }

    protected function mobileFields(): array
    {
        return ['mobile'];
    }

    public function rules(): array
    {
        return [
            ...($this->isMethod('POST') ? ['mobile' => ['required', ...FieldRules::mobile()]] : []),
            'rights' => ['required', 'array', 'min:1'],
            'rights.*' => FieldRules::oneOf(OfficePerson::RIGHTS),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return route('account.service_offices.people.index', (string) $this->route('office'));
    }

    public function attributes(): array
    {
        return (array) __('service_offices.fields');
    }
}
