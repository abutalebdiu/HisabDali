<?php

namespace App\Modules\TravelBookings\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\TravelBookings\Requests\Concerns\TypesPlan;

/** M44.03 Another plan of instalments for a booking. Added by hand (batch 27). */
class PlanRequest extends FormRequest
{
    use TypesPlan;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return self::PLAN_NUMBERS;
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->cleanPlan();
    }

    public function rules(): array
    {
        return $this->planRules();
    }

    public function attributes(): array
    {
        return (array) __('travel_bookings.fields');
    }

    protected function getRedirectUrl(): string
    {
        return route('panel.travel_bookings.dues', $this->route('booking'));
    }
}
