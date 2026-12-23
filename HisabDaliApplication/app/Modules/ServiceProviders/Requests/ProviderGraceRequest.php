<?php

namespace App\Modules\ServiceProviders\Requests;

use App\Http\Requests\FormRequest;
use Carbon\CarbonImmutable;

/** M81.10 Until when a provider who was let in before may go on without the missing checks. Added by hand (batch 23). */
class ProviderGraceRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may open this form is checked on the route (permission middleware).
        return true;
    }

    public function rules(): array
    {
        return [
            'grace_until' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.CarbonImmutable::now('Asia/Dhaka')->toDateString(), 'before_or_equal:'.CarbonImmutable::now('Asia/Dhaka')->addYear()->toDateString()],
        ];
    }

    public function attributes(): array
    {
        return (array) __('service_provider_checks.fields');
    }
}
