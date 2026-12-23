<?php

namespace App\Modules\CityBus\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;

/** M40.03 What the forms of a bus share: names of the boxes, and taka and percent to whole numbers. Added by hand (batch 26). */
abstract class BusForm extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function attributes(): array
    {
        $words = (array) __('city_bus.fields') + (array) __('bus_shares.fields');

        foreach ((array) __('city_bus.costs') as $kind => $word) {
            foreach (['amount', 'percent', 'note'] as $part) {
                $words['costs.'.$kind.'.'.$part] = $word;
            }
        }
        foreach (['fares', 'owners'] as $group) {
            foreach (['count', 'price', 'name', 'party_id', 'mobile', 'percent'] as $part) {
                isset($words[$part]) && $words[$group.'.*.'.$part] = $words[$part];
            }
        }

        return $words;
    }

    protected function paisa(string $field): int
    {
        return self::hundredths($this->validated($field));
    }

    /** Taka to paisa, and percent to hundredths of a percent. */
    protected static function hundredths(mixed $value): int
    {
        return blank($value) ? 0 : Money::toPaisa((string) $value);
    }
}
