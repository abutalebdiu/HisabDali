<?php

namespace App\Modules\SalonCustomers\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\SalonCustomers\Models\SalonCustomer;
use App\Support\FieldRules;

/** M42.06 The customer said yes to SMS, and how. Added by hand (batch 26). */
class SmsAgreeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['sms_how' => ['required', ...FieldRules::oneOf(SalonCustomer::HOW)]];
    }

    public function attributes(): array
    {
        return (array) __('salon_customers.fields');
    }
}
