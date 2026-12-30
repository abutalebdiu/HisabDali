<?php

namespace App\Modules\ServiceOffices\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ServiceOffices\Support\OfficeRules;
use App\Support\FieldRules;

/** M81.16 The picture of the trade licence or registration. Added by hand (batch 48). */
class OfficePaperRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may do it is asked by the route or the page, and again under the lock.
        return true;
    }

    protected function textFields(): array
    {
        return ['registration_no'];
    }

    public function rules(): array
    {
        return [
            'paper' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.(int) OfficeRules::get('paper_kb')],
            'registration_no' => ['nullable', ...FieldRules::shortText(60)],
        ];
    }

    public function attributes(): array
    {
        return (array) __('service_offices.fields');
    }
}
