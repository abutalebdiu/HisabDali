<?php

namespace App\Modules\TravelBookings\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M44.03 Who travels: a traveller of the agency or a name for now, a row for each person. Added by hand (batch 27). */
class WhoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['who.*.name'];
    }

    public function rules(): array
    {
        return ['who' => ['required', 'array', 'max:200'], 'who.*' => ['array'], 'who.*.traveller_id' => ['nullable', 'uuid'], 'who.*.name' => ['nullable', ...FieldRules::personName()]];
    }

    public function attributes(): array
    {
        return ['who.*.traveller_id' => __('travel_bookings.fields.traveller'), 'who.*.name' => __('travel_bookings.fields.name_now')];
    }

    protected function getRedirectUrl(): string
    {
        return route('panel.travel_bookings.show', $this->route('booking')).'#who';
    }
}
