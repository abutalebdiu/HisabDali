<?php

namespace App\Modules\HotelRooms\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\HotelRooms\Support\HotelSettings;
use App\Modules\Ledger\Support\Money;
use App\Modules\Operations\Support\ScheduleRules;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M69.01 A price of certain days: for several kinds of room at once (prices by kind), or one that is changed (price). What fits together is checked by Support\Rates. Added by hand (batch 41). */
class HotelRateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['price', 'prices.*'];
    }

    protected function textFields(): array
    {
        return ['name'];
    }

    public function rules(): array
    {
        $money = [...FieldRules::moneyOrZero(), 'max:'.HotelSettings::get('price_max')];

        return [
            'name' => ['required', ...FieldRules::shortText(80)],
            'from_on' => ['nullable', 'date_format:Y-m-d'],
            'to_on' => ['nullable', 'date_format:Y-m-d'],
            'weekdays' => ['nullable', 'array', 'max:7'],
            'weekdays.*' => ['string', Rule::in(ScheduleRules::WEEKDAYS)],
            'price' => [$this->isMethod('PUT') ? 'required' : 'nullable', ...$money],
            'prices' => ['nullable', 'array', 'max:'.HotelSettings::get('types_max')],
            'prices.*' => ['nullable', ...$money],
        ];
    }

    /** As Rates::save() takes it. @return array<string, mixed> */
    public function values(): array
    {
        $v = $this->validated();
        $paisa = fn (mixed $taka) => filled($taka) ? Money::toPaisa((string) $taka) : null;

        return ['name' => $v['name'], 'from_on' => $v['from_on'] ?? null, 'to_on' => $v['to_on'] ?? null, 'weekdays' => $v['weekdays'] ?? [], 'price_paisa' => $paisa($v['price'] ?? null), 'prices' => array_map($paisa, (array) ($v['prices'] ?? []))];
    }

    public function attributes(): array
    {
        $words = (array) __('hotel_rates.fields');

        return $words + ['prices.*' => $words['price'], 'weekdays.*' => $words['weekdays']];
    }
}
