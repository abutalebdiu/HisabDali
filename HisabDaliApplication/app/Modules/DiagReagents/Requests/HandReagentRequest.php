<?php

namespace App\Modules\DiagReagents\Requests;

use App\Modules\DiagReagents\Models\ReagentUse;
use App\Modules\DiagReagents\Support\ReagentSettings;
use App\Modules\SalonSupplies\Requests\RecipeRequest;
use App\Support\FieldRules;

/** M77.04 Reagents used without a bill: why, out of a fixed list. Added by hand (batch 45). */
class HandReagentRequest extends RecipeRequest
{
    public function rules(): array
    {
        return self::rowRules((int) ReagentSettings::get('recipe_max'), true) + ['form_key' => ['required', 'string', 'uuid'], 'day' => ['required', ...FieldRules::businessDate()], 'why' => ['required', ...FieldRules::oneOf(ReagentUse::WHY)]];
    }

    /** @return array{day: string, why: string, rows: array<int, array{item_id: string, qty: string, unit_id: ?string}>, key: string} as Uses::hand() */
    public function details(): array
    {
        $v = $this->validated();

        return ['day' => (string) $v['day'], 'why' => (string) $v['why'], 'rows' => $this->rows(), 'key' => strtolower((string) $v['form_key'])];
    }

    public function attributes(): array
    {
        return ['why' => __('diag_reagents.fields.why')] + parent::attributes();
    }
}
