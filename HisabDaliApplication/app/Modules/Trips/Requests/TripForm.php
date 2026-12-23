<?php

namespace App\Modules\Trips\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\Trips\Models\TripLoad;
use App\Modules\Trips\Support\TripSettings;
use App\Support\FieldRules;

/** M39.04 What the forms of a trip share: rules of a load, of a day and an account, costs of the road, and taka to paisa. Added by hand (batch 24). */
abstract class TripForm extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function attributes(): array
    {
        $words = (array) __('trips.fields');
        $of = [];

        foreach (['load', 'costs'] as $group) {
            foreach ($words as $key => $word) {
                $of[$group.'.'.$key] = $word;
            }
        }

        foreach (TripSettings::COSTS as $cost) {
            $of['costs.'.$cost.'.amount'] = __('trips.costs.'.$cost);
            $of['costs.'.$cost.'.note'] = __('trips.costs.'.$cost);
        }

        return $words + $of;
    }

    /** @return array<string, list<mixed>> */
    protected static function loadRules(string $at = '', bool $needed = true): array
    {
        $must = $needed ? 'required' : 'required_with:'.$at.'party_id,'.$at.'name,'.$at.'mobile,'.$at.'goods,'.$at.'rate';
        $weight = ['nullable', ...FieldRules::quantity(), 'max:'.(int) TripSettings::get('weight_max')];

        return [
            $at.'party_id' => ['nullable', 'uuid'],
            $at.'name' => ['nullable', 'min:2', ...FieldRules::shortText(100)],
            $at.'mobile' => ['nullable', ...FieldRules::mobile()],
            $at.'goods' => ['nullable', ...FieldRules::shortText(120)],
            $at.'from_place' => ['nullable', ...FieldRules::shortText(80)],
            $at.'to_place' => ['nullable', ...FieldRules::shortText(80)],
            $at.'challan_no' => ['nullable', ...FieldRules::shortText(40)],
            $at.'weight_unit' => ['nullable', ...FieldRules::oneOf(TripLoad::WEIGHT_UNITS)],
            $at.'weight_loaded' => $weight,
            $at.'weight_unloaded' => $weight,
            $at.'weigh_by' => ['nullable', ...FieldRules::oneOf(TripLoad::WEIGH_BY)],
            $at.'rate_unit' => [$must, 'nullable', ...FieldRules::oneOf(TripLoad::RATE_UNITS)],
            $at.'rate' => [$must, 'nullable', ...FieldRules::money(), 'max:100000000'],
            $at.'note' => ['nullable', ...FieldRules::shortText(300)],
        ];
    }

    /** @return list<string> */
    protected static function loadNumbers(string $at = ''): array
    {
        return [$at.'weight_loaded', $at.'weight_unloaded', $at.'rate'];
    }

    /** @return list<string> */
    protected static function loadTexts(string $at = ''): array
    {
        return array_map(fn (string $f) => $at.$f, ['name', 'goods', 'from_place', 'to_place', 'challan_no', 'note']);
    }

    /** For Loads::put; null when nothing was filled in. @param array<string, mixed> $load @return ?array<string, mixed> */
    protected static function loadValues(array $load): ?array
    {
        return blank($load['rate'] ?? null) ? null : ['rate' => Money::toPaisa((string) $load['rate']), 'weigh_by' => $load['weigh_by'] ?? 'loaded', 'weight_unit' => $load['weight_unit'] ?? 'ton'] + $load;
    }

    /** @return array<string, list<mixed>> */
    protected static function costRules(): array
    {
        $rules = ['costs' => ['nullable', 'array:'.implode(',', TripSettings::COSTS)]];

        foreach (TripSettings::COSTS as $cost) {
            $rules['costs.'.$cost.'.amount'] = ['nullable', ...FieldRules::moneyOrZero()];
            $rules['costs.'.$cost.'.note'] = ['nullable', ...FieldRules::shortText(120)];
        }

        return $rules;
    }

    /** @return array<string, array{amount: int, note: ?string}> */
    public function costs(): array
    {
        return array_map(fn ($c) => ['amount' => self::paisa($c['amount'] ?? null), 'note' => $c['note'] ?? null], (array) $this->validated('costs'));
    }

    protected static function paisa(mixed $taka): int
    {
        return blank($taka) ? 0 : Money::toPaisa((string) $taka);
    }
}
