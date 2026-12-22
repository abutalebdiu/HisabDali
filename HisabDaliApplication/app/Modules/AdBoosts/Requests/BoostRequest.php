<?php

namespace App\Modules\AdBoosts\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\AdBoosts\Models\AdPrice;
use App\Support\FieldRules;

/** M80.11 What the poster picked: "top:7:15000" is feature, days and the price that stood on the button; the price that counts is read again on the server. Added by hand (batch 20). */
class BoostRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $parts = array_pad(explode(':', is_string($this->input('pick')) ? $this->input('pick') : '', 3), 3, null);
        $this->merge(['feature' => $parts[0], 'days' => $parts[1] === '' ? 0 : $parts[1], 'seen' => $parts[2]]);
    }

    public function rules(): array
    {
        return ['pick' => ['required', 'string', 'max:60'], 'feature' => ['required', ...FieldRules::oneOf(AdPrice::FEATURES)], 'days' => ['required', ...FieldRules::count(0, 365)], 'seen' => ['required', 'integer', 'min:1']];
    }

    public function messages(): array
    {
        return ['*' => __('ad_boosts.errors.not_offered')];
    }
}
