<?php

namespace App\Modules\Trips\Requests;

use App\Support\FieldRules;

/** M39.04 Fares of a bus: tickets and the fare of one, or one sum. Added by hand (batch 24). */
class FareRequest extends TripForm
{
    protected function numericFields(): array
    {
        return ['tickets', 'fare', 'fare_amount'];
    }

    protected function textFields(): array
    {
        return ['label'];
    }

    public function rules(): array
    {
        return [
            'day' => ['required', ...FieldRules::businessDate()], 'label' => ['nullable', ...FieldRules::shortText(80)],
            'tickets' => ['nullable', 'required_with:fare', ...FieldRules::count(1, 100000)], 'fare' => ['nullable', 'required_with:tickets', ...FieldRules::money(), 'max:100000'],
            'fare_amount' => ['nullable', 'required_without:tickets', ...FieldRules::money()], 'account_id' => ['required', 'uuid'], 'key' => ['required', 'uuid'],
        ];
    }

    /** For TripBook::fare(). @return array{day: string, label: ?string, tickets: ?int, fare: ?int, amount: ?int, account_id: string, key: string} */
    public function values(): array
    {
        $v = $this->validated();

        return ['day' => $v['day'], 'label' => $v['label'] ?? null, 'tickets' => blank($v['tickets'] ?? null) ? null : (int) $v['tickets'], 'fare' => self::paisa($v['fare'] ?? null) ?: null, 'amount' => self::paisa($v['fare_amount'] ?? null) ?: null, 'account_id' => $v['account_id'], 'key' => $v['key']];
    }
}
