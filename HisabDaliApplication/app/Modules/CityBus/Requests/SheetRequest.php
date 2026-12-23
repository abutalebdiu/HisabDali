<?php

namespace App\Modules\CityBus\Requests;

use App\Modules\CityBus\Models\BusSheet;
use App\Modules\CityBus\Support\BusSettings;
use App\Support\FieldRules;

/** M40.03 The sums of a day: crew, tickets in one sum, costs and cash; with the bus and the day when the sheet is new. Added by hand (batch 26). */
class SheetRequest extends BusForm
{
    protected function numericFields(): array
    {
        return ['rounds', 'count', 'sum', 'handed', 'costs.*.amount', 'costs.*.percent'];
    }

    protected function mobileFields(): array
    {
        return ['conductor_mobile', 'helper_mobile'];
    }

    protected function textFields(): array
    {
        return ['conductor_name', 'helper_name', 'diff_reason', 'note', 'costs.*.note'];
    }

    public function rules(): array
    {
        $rules = [
            'driver_id' => ['nullable', 'string', 'regex:/^(auto|none|[0-9a-fA-F]{8}(-[0-9a-fA-F]{4}){3}-[0-9a-fA-F]{12})$/'],
            'rounds' => ['nullable', ...FieldRules::count(0, (int) BusSettings::get('rounds_max'))], 'count' => ['nullable', ...FieldRules::count(0, 100000)], 'sum' => ['nullable', ...FieldRules::moneyOrZero()],
            'costs' => ['nullable', 'array:'.implode(',', array_keys(BusSettings::COSTS))], 'fuel_fill_id' => ['nullable', 'uuid'], 'fuel_ok' => ['nullable', 'boolean'],
            'handed' => ['nullable', ...FieldRules::moneyOrZero()], 'account_id' => ['nullable', 'uuid'], 'short_to' => ['nullable', ...FieldRules::oneOf([BusSheet::CONDUCTOR, BusSheet::LET_OFF])], 'over_to' => ['nullable', ...FieldRules::oneOf([BusSheet::INCOME, BusSheet::CONDUCTOR])],
            'diff_reason' => ['nullable', ...FieldRules::shortText(200)], 'diff_ok' => ['nullable', 'boolean'], 'note' => ['nullable', ...FieldRules::shortText(300)], 'action' => ['nullable', ...FieldRules::oneOf(['draft', 'close'])],
        ];

        foreach (['conductor', 'helper'] as $who) {
            $rules += [$who.'_id' => ['nullable', 'uuid'], $who.'_name' => ['nullable', 'min:2', ...FieldRules::shortText(100)], $who.'_mobile' => ['nullable', ...FieldRules::mobile()]];
        }
        foreach (array_keys(BusSettings::COSTS) as $kind) {
            $rules['costs.'.$kind.'.amount'] = ['nullable', ...FieldRules::moneyOrZero()];
            $rules['costs.'.$kind.'.note'] = ['nullable', ...FieldRules::shortText(120)];
        }
        foreach (BusSettings::WAGES as $kind) {
            $rules['costs.'.$kind.'.percent'] = ['nullable', ...FieldRules::percent()];
        }

        return $rules + ($this->isMethod('POST') ? self::newRules() : []);
    }

    /** @return array<string, list<mixed>> */
    public static function newRules(): array
    {
        return ['key' => ['required', 'uuid'], 'asset_id' => ['required', 'uuid'], 'day' => ['required', ...FieldRules::businessDate()], 'shift' => ['required', ...FieldRules::oneOf(BusSettings::SHIFTS)]];
    }

    public function closes(): bool
    {
        return $this->validated('action') === 'close';
    }

    /** For Sheets::write() and change(). @return array<string, mixed> */
    public function values(): array
    {
        $v = $this->validated();
        $who = fn (string $w) => ['party_id' => $v[$w.'_id'] ?? null, 'name' => $v[$w.'_name'] ?? null, 'mobile' => $v[$w.'_mobile'] ?? null];

        return array_intersect_key($v, array_flip(['key', 'asset_id', 'day', 'shift'])) + [
            'driver_id' => ($v['driver_id'] ?? 'none') === 'none' ? null : $v['driver_id'], 'conductor' => $who('conductor'), 'helper' => $who('helper'), 'rounds' => blank($v['rounds'] ?? null) ? null : (int) $v['rounds'],
            'count' => blank($v['count'] ?? null) ? null : (int) $v['count'], 'sum' => $this->paisa('sum'), 'costs' => array_map(fn ($c) => ['amount' => self::hundredths($c['amount'] ?? null), 'bp' => self::hundredths($c['percent'] ?? null), 'note' => $c['note'] ?? null], (array) ($v['costs'] ?? [])),
            'fuel_fill_id' => $v['fuel_fill_id'] ?? null, 'fuel_ok' => (bool) ($v['fuel_ok'] ?? false), 'handed' => blank($v['handed'] ?? null) ? null : $this->paisa('handed'), 'account_id' => $v['account_id'] ?? null,
            'short_to' => $v['short_to'] ?? BusSheet::CONDUCTOR, 'over_to' => $v['over_to'] ?? BusSheet::INCOME, 'diff_reason' => $v['diff_reason'] ?? null, 'diff_ok' => (bool) ($v['diff_ok'] ?? false), 'note' => $v['note'] ?? null, 'close' => $this->closes(),
        ];
    }
}
