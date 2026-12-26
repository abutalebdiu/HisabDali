<?php

namespace App\Modules\Warranties\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Warranties\Models\WarrantyClaim;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M63.02 A thing taken in under warranty, and its steps: sent, back, handed over. Added by hand (batch 38). */
class ClaimRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the route asks for the key
    }

    protected function mobileFields(): array
    {
        return ['mobile'];
    }

    protected function textFields(): array
    {
        return ['thing', 'brand', 'fault', 'name', 'job_no', 'note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['has_slip' => $this->boolean('has_slip'), 'same_person' => $this->boolean('same_person'), 'anyway' => $this->boolean('anyway')]);
    }

    public function rules(): array
    {
        $business = CurrentBusiness::id();
        $day = ['required', ...FieldRules::businessDate()];

        return match (true) {
            $this->routeIs('panel.warranty_claims.send') => ['day' => $day, 'job_no' => ['nullable', ...FieldRules::shortText(60)], 'service_center_id' => ['required', 'uuid', Rule::exists('service_centers', 'id')->where('business_id', $business)]],
            $this->routeIs('panel.warranty_claims.back') => ['day' => $day, 'result' => ['required', ...FieldRules::oneOf(WarrantyClaim::RESULTS)], 'note' => ['nullable', ...FieldRules::shortText(500)], 'new_number' => ['nullable', 'string', 'max:60'], 'new_number2' => ['nullable', 'string', 'max:60'], 'anyway' => ['boolean']],
            $this->routeIs('panel.warranty_claims.hand') => ['day' => $day],
            default => [
                'form_key' => ['required', 'uuid'], 'warranty_id' => ['nullable', 'uuid', Rule::exists('warranties', 'id')->where('business_id', $business)],
                'thing' => ['nullable', 'required_without:warranty_id', ...FieldRules::shortText(160)], 'brand' => ['nullable', ...FieldRules::shortText(60)], 'number' => ['nullable', 'string', 'max:60'],
                'party_id' => ['nullable', 'uuid', Rule::exists('parties', 'id')->where('business_id', $business)->where('status', 'active')], 'name' => ['nullable', ...FieldRules::personName()], 'mobile' => ['nullable', ...FieldRules::mobile()], 'same_person' => ['boolean'],
                'fault' => ['required', 'string', 'min:3', ...FieldRules::shortText(500)], 'has_slip' => ['boolean'], 'came_on' => $day,
            ],
        };
    }

    public function attributes(): array
    {
        return array_map(strval(...), (array) __('warranty_claims.fields'));
    }
}
