<?php

namespace App\Modules\CityBus\Requests;

use App\Support\FieldRules;

/** M40.03 Share the income of a bus as the page showed it. Added by hand (batch 26). */
class ShareRequest extends BusForm
{
    protected function numericFields(): array
    {
        return ['seen'];
    }

    public function rules(): array
    {
        return ['key' => ['required', 'uuid'], 'from' => ['required', ...FieldRules::businessDate()], 'to' => ['required', ...FieldRules::businessDate()], 'other' => ['nullable', 'array', 'max:50'], 'other.*' => ['string', 'max:60'], 'wear' => ['nullable', 'boolean'],
            'seen' => ['required', 'integer'], 'day' => ['required', ...FieldRules::businessDate()]];
    }

    /** @return array{key: string, from: string, to: string, other: list<string>, wear: bool, seen: int, day: string} */
    public function values(): array
    {
        $v = $this->validated();

        return ['key' => $v['key'], 'from' => $v['from'], 'to' => $v['to'], 'other' => array_values(array_map(strval(...), (array) ($v['other'] ?? []))), 'wear' => (bool) ($v['wear'] ?? false), 'seen' => (int) $v['seen'], 'day' => $v['day']];
    }
}
