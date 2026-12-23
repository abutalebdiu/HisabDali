<?php

namespace App\Modules\SalonCustomers\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\SalonCustomers\Models\SalonCustomerNote;
use App\Support\FieldRules;

/** M42.06 A short note about a customer. Added by hand (batch 26). */
class CustomerNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['body'];
    }

    public function rules(): array
    {
        return ['kind' => ['required', ...FieldRules::oneOf(SalonCustomerNote::KINDS)], 'body' => ['required', ...FieldRules::shortText(300)]];
    }

    public function attributes(): array
    {
        return (array) __('salon_customers.fields');
    }
}
