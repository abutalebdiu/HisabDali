<?php

namespace App\Modules\HotelGuests\Requests;

use App\Http\Requests\FormRequest;

/** M69.03 One guest of the guest book. Started by hisab:crud hotel_guests, then by hand (batch 41): what may not be missing is asked again by Support\Guests. */
class HotelGuestRequest extends FormRequest
{
    use ReadsGuests;

    public function authorize(): bool
    {
        // Who may open this form is checked on the route (permission middleware).
        return true;
    }

    protected function textFields(): array
    {
        return self::guestTexts();
    }

    public function rules(): array
    {
        $rules = self::guestRules();
        $rules['name'][0] = 'required';

        return $rules;
    }

    public function messages(): array
    {
        return self::guestMessages();
    }

    public function attributes(): array
    {
        return self::guestNames();
    }
}
