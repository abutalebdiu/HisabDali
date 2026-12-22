<?php

namespace App\Modules\Agents\Requests;

use App\Modules\Agents\Support\AgentSettings;
use App\Support\FieldRules;
use App\Support\Site\Locations;
use App\Support\Site\Upazilas;
use Illuminate\Validation\Validator;

/** M19.05 One district, some of its upazilas and, for each, only some unions if wanted: rows zones[n][upazila], zones[n][unions]. Added by hand (batch 17). */
trait ReadsAgentZones
{
    /** @return array<string, mixed> */
    protected function zoneRules(): array
    {
        return [
            'district' => ['required', ...FieldRules::oneOf(array_keys(Locations::districts()))],
            'zones' => ['required', 'array', 'max:'.(int) AgentSettings::get('max_zones')],
            'zones.*.upazila' => ['nullable', 'string', 'max:80', Upazilas::rule($this->input('district'))],
            'zones.*.unions' => ['nullable', ...FieldRules::shortText(500)],
        ];
    }

    protected function checkZones(Validator $validator): void
    {
        if (! $validator->errors()->hasAny(['district', 'zones', 'zones.*']) && $this->zones() === []) {
            $validator->errors()->add('zones.0.upazila', __('agents.errors.no_zone'));
        }

        foreach ($this->zones() as $i => $zone) {
            if (count($zone['unions']) > (int) AgentSettings::get('unions_max')) {
                $validator->errors()->add('zones.'.$i.'.unions', __('agents.errors.too_many_unions'));
            }
        }
    }

    /** @return list<array{district: string, upazila: string, unions: list<string>}> */
    public function zones(): array
    {
        $out = [];

        foreach ((array) $this->input('zones') as $row) {
            $upazila = is_array($row) ? ($row['upazila'] ?? null) : null;

            if (! is_string($upazila) || $upazila === '') {
                continue;
            }

            $names = preg_split('/[,،;\n]+/u', is_string($row['unions'] ?? null) ? $row['unions'] : '') ?: [];
            $out[] = ['district' => (string) $this->input('district'), 'upazila' => $upazila, 'unions' => array_values(array_unique(array_filter(array_map(fn ($n) => mb_substr(trim($n), 0, 60), $names))))];
        }

        return $out;
    }

    /** @return array<string, string> */
    protected function zoneNames(): array
    {
        return ['district' => __('agents.fields.district'), 'zones' => __('agents.fields.zones'), 'zones.*.upazila' => __('agents.fields.upazila'), 'zones.*.unions' => __('agents.fields.unions')];
    }
}
