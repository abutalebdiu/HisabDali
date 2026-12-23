<?php

namespace App\Modules\SalonCustomers\Requests;

use App\Http\Requests\FormRequest;

/** M42.06 Who and what a customer usually takes. Added by hand (batch 26). */
class UsualRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['usual_staff_id' => ['nullable', 'uuid'], 'usual_service_id' => ['nullable', 'uuid']];
    }

    public function attributes(): array
    {
        return (array) __('salon_customers.fields');
    }
}
