<?php

namespace App\Modules\AdPackages\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M80.12 What the business picked: "id:3:150000" is the package, the months and the sum that stood on the button; the price that counts is read again on the server. Added by hand (batch 22). */
class AdPackageBuyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $parts = array_pad(explode(':', is_string($this->input('pick')) ? $this->input('pick') : '', 3), 3, null);
        $this->merge(['package' => $parts[0], 'months' => $parts[1], 'seen' => $parts[2]]);
    }

    public function rules(): array
    {
        return ['pick' => ['required', 'string', 'max:80'], 'package' => ['required', 'uuid'], 'months' => ['required', ...FieldRules::count(1, 36)], 'seen' => ['required', ...FieldRules::count(1)]];
    }

    public function messages(): array
    {
        return ['*' => __('ad_package.errors.not_offered')];
    }
}
