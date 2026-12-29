<?php

namespace App\Modules\HotelRooms\Requests;

use App\Http\Requests\FormRequest;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M69.01 Several rooms at one press, from a number to a number (Support\Rooms::span). Added by hand (batch 41). */
class ManyRoomsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['from', 'to', 'floor'];
    }

    public function rules(): array
    {
        return [
            'from' => ['required', ...FieldRules::shortText(20)],
            'to' => ['required', ...FieldRules::shortText(20)],
            'type_id' => ['required', 'uuid', Rule::exists('hotel_room_types', 'id')->where('business_id', CurrentBusiness::id())],
            'floor' => ['nullable', ...FieldRules::shortText(40)],
        ];
    }

    public function attributes(): array
    {
        return (array) __('hotel_rooms.fields');
    }
}
