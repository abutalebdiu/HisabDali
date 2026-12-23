<?php

namespace App\Modules\TravelBookings\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M44.03 What an agency sets for bookings. Added by hand (batch 27). */
class BookingSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['booking_remind_days'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['booking_income_auto' => $this->boolean('booking_income_auto'), 'booking_notice' => $this->boolean('booking_notice')]);
    }

    public function rules(): array
    {
        return ['booking_income_auto' => ['boolean'], 'booking_notice' => ['boolean'], 'booking_remind_days' => ['required', ...FieldRules::count(0, 30)]];
    }

    public function attributes(): array
    {
        return (array) __('travel_bookings.fields');
    }
}
