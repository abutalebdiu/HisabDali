<?php

namespace App\Modules\StaffLeaving\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\StaffLeaving\Models\StaffCertificate;
use App\Modules\StaffLeaving\Support\LeavingSettings;
use App\Modules\StaffMoney\Requests\Concerns\TakaAndMonths;
use App\Support\FieldRules;

/** M79.11 A paper for an employee: a draft, giving it out, cancelling it. Added by hand (batch 26). */
class CertificateRequest extends FormRequest
{
    use TakaAndMonths;

    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['name', 'post', 'work', 'signer_name', 'signer_post', 'reason'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->digitsIn(['from_day', 'to_day', 'given_on']);
    }

    public function rules(): array
    {
        if ($this->routeIs('*.give')) {
            return ['given_on' => ['required', ...FieldRules::businessDate()]];
        }

        if ($this->routeIs('*.cancel')) {
            [$min, $max] = (array) LeavingSettings::get('reason');

            return ['reason' => ['required', 'string', 'min:'.$min, 'max:'.$max]];
        }

        $new = $this->routeIs('*.store');
        $kind = $new ? $this->input('kind') : $this->route('certificate')?->kind;

        return [
            'employee_id' => $new ? ['required', 'uuid'] : ['prohibited'],
            'kind' => $new ? ['required', ...FieldRules::oneOf(StaffCertificate::KINDS)] : ['prohibited'],
            'language' => ['required', ...FieldRules::oneOf(['bn', 'en'])],
            'name' => ['required', ...FieldRules::shortText(100)],
            'post' => ['nullable', ...FieldRules::shortText(80)],
            'from_day' => ['required', ...FieldRules::businessDate()],
            'to_day' => $kind === StaffCertificate::WORKING ? ['nullable'] : ['required', ...FieldRules::businessDate(), 'after_or_equal:from_day'],
            'work' => ['nullable', ...FieldRules::shortText(300)],
            'conduct' => ['nullable', ...FieldRules::oneOf(StaffCertificate::CONDUCT)],
            'signer_name' => ['nullable', ...FieldRules::shortText(100)],
            'signer_post' => ['nullable', ...FieldRules::shortText(80)],
        ];
    }

    /** @return array<string, mixed> */
    public function details(): array
    {
        return array_map(fn ($v) => blank($v) ? null : $v, array_replace(array_fill_keys(['post', 'to_day', 'work', 'conduct', 'signer_name', 'signer_post'], null), $this->safe()->except(['employee_id', 'kind'])));
    }

    public function attributes(): array
    {
        return (array) __('staff_certificates.fields');
    }
}
