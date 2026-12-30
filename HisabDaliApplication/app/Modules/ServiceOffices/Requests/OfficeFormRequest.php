<?php

namespace App\Modules\ServiceOffices\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\ServiceOffices\Models\ServiceOffice;
use App\Modules\ServiceProviders\Requests\ChecksPublicWords;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/** M81.16 The form of an office or institution: name and kind; the rest may be left out. Added by hand (batch 48). */
class OfficeFormRequest extends FormRequest
{
    use ChecksPublicWords;

    public function authorize(): bool
    {
        // Who may do it is asked by the route or the page, and again under the lock.
        return true;
    }

    protected function numericFields(): array
    {
        return ['approval_above', 'bin'];
    }

    protected function textFields(): array
    {
        return ['name', 'registration_no'];
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'min:3', ...FieldRules::shortText(120)],
            'kind' => ['required', ...FieldRules::oneOf(ServiceOffice::KINDS)],
            'registration_no' => ['nullable', ...FieldRules::shortText(60)],
            'bin' => ['nullable', 'string', 'regex:/^[0-9][0-9-]{7,18}$/'],
            // always, or only above a sum.
            'approval' => ['required', ...FieldRules::oneOf(['always', 'above'])],
            'approval_above' => ['nullable', 'required_if:approval,above', ...FieldRules::money()],
            'contact_user_id' => ['nullable', 'uuid'],
            'business_id' => ['nullable', 'uuid'],
        ];
    }

    public function after(): array
    {
        // Providers read the name before they say yes: no telephone number in it.
        return [fn (Validator $v) => $this->checkWords($v, ['name' => false])];
    }

    /** What Offices takes. @return array{name: string, kind: string, registration_no: ?string, bin: ?string, approval_above_paisa: ?int} */
    public function office(): array
    {
        return ['name' => (string) $this->validated('name'), 'kind' => (string) $this->validated('kind'), 'registration_no' => $this->validated('registration_no') ?: null, 'bin' => $this->validated('bin') ?: null,
            'approval_above_paisa' => $this->validated('approval') === 'above' ? Money::toPaisa((string) $this->validated('approval_above')) : null];
    }

    public function attributes(): array
    {
        return (array) __('service_offices.fields');
    }
}
