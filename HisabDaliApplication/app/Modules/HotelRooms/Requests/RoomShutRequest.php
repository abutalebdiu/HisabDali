<?php

namespace App\Modules\HotelRooms\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M69.01 Days a room is not let, and why. Added by hand (batch 41). */
class RoomShutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['why'];
    }

    public function rules(): array
    {
        return ['from_on' => ['required', 'date_format:Y-m-d'], 'to_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from_on'], 'why' => ['required', ...FieldRules::shortText(200)]];
    }

    public function attributes(): array
    {
        return (array) __('hotel_rooms.fields');
    }
}
