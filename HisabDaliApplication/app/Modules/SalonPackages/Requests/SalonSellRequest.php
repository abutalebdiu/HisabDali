<?php

namespace App\Modules\SalonPackages\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\SalonPackages\Requests\Concerns\PaysNow;
use App\Support\FieldRules;

/** M42.03 Selling a package or a card: what, to whom, and the money. Added by hand (batch 26). */
class SalonSellRequest extends FormRequest
{
    use PaysNow;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['payments.*.amount'];
    }

    protected function mobileFields(): array
    {
        return ['new_mobile'];
    }

    protected function textFields(): array
    {
        return ['new_name', 'override_reason'];
    }

    public function rules(): array
    {
        return [
            'form_key' => ['required', 'uuid'],
            'plan_id' => ['required', 'uuid'],
            'party_id' => ['nullable', 'uuid', 'required_without:new_mobile'],
            'new_name' => ['nullable', ...FieldRules::shortText(100)],
            'new_mobile' => ['nullable', ...FieldRules::mobile()],
        ] + $this->payRules();
    }

    public function messages(): array
    {
        return ['party_id.required_without' => __('salon_packages.errors.who')];
    }

    public function attributes(): array
    {
        return ['plan_id' => __('salon_packages.plan'), 'party_id' => __('salon_packages.customer'), 'new_name' => __('salon_packages.new_name'), 'new_mobile' => __('salon_packages.new_mobile')] + $this->payNames();
    }

    /** @return array<string, mixed> */
    public function details(): array
    {
        return $this->safe()->only(['form_key', 'party_id', 'new_name', 'new_mobile']) + $this->pay();
    }
}
