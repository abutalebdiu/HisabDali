<?php

namespace App\Modules\MessMeals\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Mess\Support\Mess;
use App\Modules\MessMeals\Support\Counts;
use App\Support\FieldRules;

/** M54.02 What a meal counts, and who may write until when. Added by hand (batch 33). */
class MealSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // permission on the route
    }

    public function rules(): array
    {
        $rules = ['own_meals' => ['nullable', 'boolean'], 'own_until' => ['nullable', ...FieldRules::oneOf(array_map('strval', range(6, 23)))]];

        foreach (Mess::MEALS as $kind) {
            $rules['counts.'.$kind] = ['required', ...FieldRules::oneOf(array_map('strval', Counts::VALUES))];
        }

        return $rules;
    }

    /** @return array{counts: array<string, int>, own_meals: bool, own_until: ?int} */
    public function values(): array
    {
        $until = $this->validated('own_until');

        return ['counts' => array_map(intval(...), $this->validated('counts')), 'own_meals' => $this->boolean('own_meals'), 'own_until' => $until === null || $until === '' ? null : (int) $until];
    }

    public function attributes(): array
    {
        $out = ['own_until' => __('mess_meals.settings.own_until')];

        foreach (Mess::MEALS as $kind) {
            $out['counts.'.$kind] = __('mess.meals.'.$kind);
        }

        return $out;
    }
}
