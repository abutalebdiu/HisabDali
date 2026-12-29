<?php

namespace App\Modules\DiagReagents\Requests;

use App\Modules\DiagReagents\Models\DiagReagent;
use App\Support\FieldRules;

/** M77.04 The fields a centre adds to an item, the same on all three forms. Added by hand (batch 45). */
trait AboutReagent
{
    /** @return array<string, mixed> */
    protected function goodRules(): array
    {
        return ['kind' => ['required', ...FieldRules::oneOf(DiagReagent::KINDS)], 'keep_cool' => ['required', 'boolean'], 'tests_each' => ['nullable', ...FieldRules::count(1, 100000)], 'company_name' => ['nullable', ...FieldRules::shortText(100)]];
    }

    /** @return array<string, mixed> as Reagents takes it */
    public function good(): array
    {
        return array_intersect_key($this->validated(), array_flip(['kind', 'keep_cool', 'tests_each', 'company_name']));
    }
}
