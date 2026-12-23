<?php

namespace App\Modules\Rentals\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\Rentals\Models\RentalRate;
use App\Modules\Rentals\Support\RentalSettings;
use App\Support\FieldRules;

/** M39.01 Rates of one vehicle, or the usual ones of the business; an empty box is none. Added by hand (batch 24). */
class RateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return array_map(self::box(...), RentalRate::FIELDS);
    }

    public function rules(): array
    {
        return collect(RentalRate::FIELDS)->mapWithKeys(fn (string $f) => [self::box($f) => ['nullable', ...($f === 'day_km' ? FieldRules::count(1, (int) RentalSettings::get('km_max')) : FieldRules::moneyOrZero())]])->all();
    }

    /** @return array<string, ?int> in paisa, km as they are */
    public function values(): array
    {
        return collect(RentalRate::FIELDS)->mapWithKeys(function (string $f) {
            $typed = $this->validated(self::box($f));

            return [$f => blank($typed) ? null : ($f === 'day_km' ? (int) $typed : Money::toPaisa((string) $typed))];
        })->all();
    }

    /** "hour_paisa" is the box "hour". */
    public static function box(string $field): string
    {
        return str_replace('_paisa', '', $field);
    }

    public function attributes(): array
    {
        return (array) __('rentals.rates.fields');
    }
}
