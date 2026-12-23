<?php

namespace App\Modules\SalonCustomers\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M42.06 What to take care of with a customer (health data), with the tick that the customer wants it kept. The words are never put back into the session: bootstrap/app.php, dontFlash. Added by hand (batch 26). */
class CareRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['care_text'];
    }

    public function rules(): array
    {
        return ['care_text' => ['required', ...FieldRules::longText(500)], 'care_wanted' => ['nullable', 'boolean']];
    }

    public function attributes(): array
    {
        return (array) __('salon_customers.fields');
    }
}
