<?php

namespace App\Modules\CityBus\Requests;

use App\Modules\CityBus\Support\BusSettings;
use App\Support\FieldRules;

/** M40.03 One round: route, times, and its tickets by fare or as one sum. Added by hand (batch 26). */
class RoundRequest extends BusForm
{
    protected function numericFields(): array
    {
        return ['fares.*.count', 'fares.*.price', 'round_sum', 'round_count', 'out_at', 'in_at'];
    }

    protected function textFields(): array
    {
        return ['fares.*.name', 'round_note'];
    }

    public function rules(): array
    {
        return [
            'key' => ['required', 'uuid'], 'route_id' => ['nullable', 'uuid'], 'out_at' => ['nullable', 'date_format:H:i'], 'in_at' => ['nullable', 'date_format:H:i'], 'round_note' => ['nullable', ...FieldRules::shortText(120)],
            'fares' => ['nullable', 'array', 'max:'.(int) BusSettings::get('fares_max')], 'fares.*.name' => ['nullable', ...FieldRules::shortText(60)], 'fares.*.price' => ['required_with:fares.*.count', 'nullable', ...FieldRules::money()], 'fares.*.count' => ['nullable', ...FieldRules::count(0, 10000)],
            'round_sum' => ['nullable', ...FieldRules::moneyOrZero()], 'round_count' => ['nullable', ...FieldRules::count(0, 10000)],
        ];
    }

    /** @return array{key: string, route_id: ?string, out_at: ?string, in_at: ?string, note: ?string, fares: list<array{name: ?string, paisa: int, count: int}>, sum: int, count: ?int} */
    public function values(): array
    {
        $v = $this->validated();
        $fares = collect((array) ($v['fares'] ?? []))->filter(fn ($f) => (int) ($f['count'] ?? 0) > 0)->map(fn ($f) => ['name' => $f['name'] ?? null, 'paisa' => self::hundredths($f['price']), 'count' => (int) $f['count']])->values()->all();

        return ['key' => $v['key'], 'route_id' => $v['route_id'] ?? null, 'out_at' => $v['out_at'] ?? null, 'in_at' => $v['in_at'] ?? null, 'note' => $v['round_note'] ?? null, 'fares' => $fares, 'sum' => $this->paisa('round_sum'), 'count' => blank($v['round_count'] ?? null) ? null : (int) $v['round_count']];
    }
}
