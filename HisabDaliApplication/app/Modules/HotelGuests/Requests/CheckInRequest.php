<?php

namespace App\Modules\HotelGuests\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\HotelGuests\Support\GuestSettings;
use App\Modules\HotelGuests\Support\TypedForm;
use App\Support\FieldRules;

/** M69.03 The check-in: how many came, and at least the first guest. Rows without a name are left out, unless something else was written in them. Added by hand (batch 41). */
class CheckInRequest extends FormRequest
{
    use ReadsGuests;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['adults', 'children'];
    }

    protected function textFields(): array
    {
        return self::guestTexts('guests.*.');
    }

    public function rules(): array
    {
        return [
            'adults' => ['required', ...FieldRules::count(1, 999)],
            'children' => ['nullable', ...FieldRules::count(0, 999)],
            'fits' => ['nullable', 'boolean'],
            'day' => ['nullable', ...FieldRules::businessDate()],
            'more' => ['nullable', 'boolean'],
            'guests' => ['required', 'array', 'max:'.(int) GuestSettings::get('guests_max')],
            'guests.*' => ['array'],
            'guests.*.id' => ['nullable', 'uuid'],
        ] + self::guestRules('guests.*.') + self::topSecret();
    }

    /** As Guests::checkIn() takes it. @return array<string, mixed> */
    public function details(): array
    {
        $v = $this->validated();
        $rows = [];

        foreach (array_values((array) $v['guests']) as $i => $row) {
            $said = array_filter(array_intersect_key($row, array_flip(['id', 'name', 'from', 'to', 'relation', 'country', 'seen_kind'])), filled(...));
            ($i === 0 || $said !== []) && $rows[] = $row;
        }

        return ['adults' => (int) $v['adults'], 'children' => (int) ($v['children'] ?? 0), 'fits' => ! empty($v['fits']), 'day' => $v['day'] ?? null, 'guests' => $rows];
    }

    /** @return array<string, list<string>> */
    private static function topSecret(): array
    {
        return array_fill_keys(TypedForm::SECRET, ['prohibited']);
    }

    public function messages(): array
    {
        return self::guestMessages('guests.*.') + self::guestMessages();
    }

    public function attributes(): array
    {
        return self::guestNames('guests.*.') + self::guestNames();
    }
}
