<?php

namespace App\Modules\Trips\Requests;

use App\Modules\Trips\Support\TripSettings;
use App\Support\FieldRules;

/**
 * M39.04 Money of a customer in or out, a freight written before the end, less
 * paid than agreed, money for the road, or one sum for several loads: a day, an
 * amount, an account and the key of the form. The name of the route says what
 * else is needed. Added by hand (batch 24).
 */
class MoneyRequest extends TripForm
{
    protected function numericFields(): array
    {
        return ['amount', 'paid'];
    }

    protected function textFields(): array
    {
        return ['why'];
    }

    public function rules(): array
    {
        $freight = $this->routeIs('panel.trips.loads.freight');
        $reduce = $this->routeIs('panel.trips.loads.reduce');

        return [
            'day' => ['required', ...FieldRules::businessDate()],
            'amount' => [$freight ? 'nullable' : 'required', ...FieldRules::money()],
            'paid' => ['nullable', ...FieldRules::moneyOrZero()],
            'account_id' => [$reduce ? 'nullable' : ($freight ? 'required_with:paid' : 'required'), 'nullable', 'uuid'],
            'why' => [$reduce ? 'required' : 'nullable', 'min:'.(int) TripSettings::get('reason_min'), ...FieldRules::shortText(200)],
            'key' => ['required', 'uuid'],
            'loads' => ['nullable', 'array', 'max:'.(int) TripSettings::get('bill_max')],
            'loads.*' => ['uuid'],
        ];
    }

    public function amount(): int
    {
        return self::paisa($this->validated('amount'));
    }

    public function paid(): int
    {
        return self::paisa($this->validated('paid'));
    }
}
