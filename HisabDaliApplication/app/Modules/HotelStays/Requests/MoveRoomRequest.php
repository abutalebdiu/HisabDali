<?php

namespace App\Modules\HotelStays\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\HotelRooms\Support\HotelSettings;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;

/** M69.02 A guest goes to another room, from a night on, with a word why. Added by hand (batch 41). */
class MoveRoomRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['move_price'];
    }

    protected function textFields(): array
    {
        return ['move_reason'];
    }

    public function rules(): array
    {
        return ['from_room' => ['required', 'uuid'], 'to_room' => ['required', 'uuid'], 'from_night' => ['required', 'date_format:Y-m-d'], 'move_reason' => ['required', ...HotelStayRequest::noNumber(), ...FieldRules::shortText(200)],
            'move_price' => ['nullable', ...FieldRules::moneyOrZero(), 'max:'.HotelSettings::get('price_max')], 'fits' => ['nullable', 'boolean']];
    }

    /** @return array<string, mixed> the last argument of Stays::moveRoom() */
    public function more(): array
    {
        $v = $this->validated();

        return ['price_paisa' => filled($v['move_price'] ?? null) ? Money::toPaisa((string) $v['move_price']) : null, 'fits' => ! empty($v['fits'])] + HotelStayRequest::rights();
    }

    public function messages(): array
    {
        return ['move_reason.not_regex' => __('hotel_stays.errors.number_in_words')];
    }

    public function attributes(): array
    {
        return (array) __('hotel_stays.fields');
    }
}
