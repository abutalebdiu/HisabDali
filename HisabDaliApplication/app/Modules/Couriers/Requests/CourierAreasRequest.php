<?php

namespace App\Modules\Couriers\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;
use App\Support\Site\Upazilas;

/** M19.04 One district of a courier and its upazilas; the key '_' is the district itself. Added by hand (batch 17). */
class CourierAreasRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'areas' => ['required', 'array:_,'.implode(',', array_keys(Upazilas::names((string) $this->route('district'))))],
            'areas.*' => ['array:served,their_city,their_zone,their_area'],
            'areas.*.served' => ['nullable', ...FieldRules::oneOf(['yes', 'no'])],
            'areas.*.their_city' => ['nullable', ...FieldRules::shortText(40)],
            'areas.*.their_zone' => ['nullable', ...FieldRules::shortText(40)],
            'areas.*.their_area' => ['nullable', ...FieldRules::shortText(40)],
        ];
    }

    /** @return array<string, array{served: ?bool, their_city: ?string, their_zone: ?string, their_area: ?string}> */
    public function areas(): array
    {
        $names = Upazilas::names((string) $this->route('district'));
        $out = [];

        foreach ($this->validated('areas') as $key => $row) {
            $out[$key === '_' ? '' : $names[(int) $key]] = [
                'served' => match ($row['served'] ?? null) {
                    'yes' => true, 'no' => false, default => null
                },
            ] + array_map(fn ($k) => ($row[$k] ?? null) ?: null, ['their_city' => 'their_city', 'their_zone' => 'their_zone', 'their_area' => 'their_area']);
        }

        return $out;
    }

    public function attributes(): array
    {
        return collect(['served', 'their_city', 'their_zone', 'their_area'])->mapWithKeys(fn ($k) => ['areas.*.'.$k => __('couriers.areas.'.$k)])->all();
    }
}
