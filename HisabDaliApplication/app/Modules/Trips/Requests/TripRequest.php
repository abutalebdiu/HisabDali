<?php

namespace App\Modules\Trips\Requests;

use App\Modules\Trips\Models\Trip;
use App\Support\Access\Access;
use App\Support\FieldRules;

/** M39.04 A trip: a new one with its first load, the money for the road and "it went"; or what is changed of one. Added by hand (batch 24). */
class TripRequest extends TripForm
{
    protected function numericFields(): array
    {
        return ['odometer_out', 'road_amount', ...self::loadNumbers('load.')];
    }

    protected function mobileFields(): array
    {
        return ['load.mobile'];
    }

    protected function textFields(): array
    {
        return ['helper', 'route_from', 'route_to', 'note', ...self::loadTexts('load.')];
    }

    public function rules(): array
    {
        $rules = [
            'kind' => ['required', ...FieldRules::oneOf(Trip::KINDS)],
            'asset_id' => ['required', 'uuid'],
            'driver_id' => ['nullable', 'uuid'],
            'helper' => ['nullable', ...FieldRules::shortText(100)],
            'route_from' => ['required', ...FieldRules::shortText(80)],
            'route_to' => ['required', ...FieldRules::shortText(80)],
            'from_on' => ['required', ...FieldRules::planDate()],
            'to_on' => ['nullable', ...FieldRules::planDate()],
            'odometer_out' => ['nullable', 'numeric', 'decimal:0,1', 'min:0', 'max:9999999'],
            'note' => ['nullable', ...FieldRules::shortText(500)],
        ];

        if ($this->isMethod('PUT')) {
            return $rules;
        }

        return $rules + [
            'key' => ['required', 'uuid'],
            'started' => ['nullable', 'boolean'],
            'road_amount' => ['nullable', ...FieldRules::moneyOrZero()],
            'road_account_id' => ['nullable', 'uuid', 'required_with:road_amount'],
            'road_key' => ['nullable', 'uuid', 'required_with:road_amount'],
        ] + ($this->input('kind') === Trip::LOAD ? ['load' => ['nullable', 'array']] + self::loadRules('load.', false) : []);
    }

    /** For Trips::create() and change(). @return array<string, mixed> */
    public function values(): array
    {
        $v = $this->validated();
        $load = $v['load'] ?? null;
        $road = self::paisa($v['road_amount'] ?? null);

        return array_diff_key($v, array_flip(['load', 'road_amount', 'road_account_id', 'road_key'])) + [
            'load' => is_array($load) ? self::loadValues($load) : null,
            // Money goes out only with its own right.
            'road' => $road > 0 && Access::allows('transport.trip.money.take') ? ['amount' => $road, 'account_id' => (string) $v['road_account_id'], 'key' => (string) $v['road_key']] : null,
        ];
    }
}
