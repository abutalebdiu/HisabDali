<?php

namespace App\Modules\MessMeals\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\MessMeals\Support\Turns;
use App\Support\FieldRules;

/** M54.03 Planning a time: from, until, days each, the order as a number beside every name (empty or 0 = no turn), who begins. Added by hand (batch 33). */
class TurnPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // permission on the route
    }

    protected function numericFields(): array
    {
        return ['days', 'order.*'];
    }

    public function rules(): array
    {
        return ['from' => ['required', ...FieldRules::planDate()], 'until' => ['required', ...FieldRules::planDate()], 'days' => ['required', ...FieldRules::count(1, Turns::LONGEST)],
            'order' => ['required', 'array', 'max:200'], 'order.*' => ['nullable', ...FieldRules::count(0, 999)], 'start' => ['nullable', 'uuid'], 'replace' => ['nullable', 'boolean']];
    }

    /** Member ids in the order wanted, beginning with who starts. @return list<string> */
    public function order(): array
    {
        $said = array_filter(array_map(intval(...), (array) $this->validated('order')), fn (int $n) => $n > 0);
        asort($said);
        $ids = array_map(strval(...), array_keys($said));
        $at = array_search((string) $this->validated('start'), $ids, true);

        return $at === false ? $ids : [...array_slice($ids, $at), ...array_slice($ids, 0, $at)];
    }

    public function attributes(): array
    {
        return (array) __('mess_turns.plan.fields') + ['order.*' => __('mess_turns.plan.fields.order')];
    }
}
