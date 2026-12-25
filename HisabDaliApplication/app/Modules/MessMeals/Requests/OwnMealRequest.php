<?php

namespace App\Modules\MessMeals\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M54.02 A member writes his own meals and guests of a day. Added by hand (batch 33). */
class OwnMealRequest extends FormRequest
{
    use ReadsMeals;

    public function authorize(): bool
    {
        return true; // permission on the route
    }

    protected function numericFields(): array
    {
        return ['meals.own.*', 'meals.guest.*'];
    }

    public function rules(): array
    {
        return ['day' => ['required', ...FieldRules::planDate()], 'meals' => ['required', 'array'], 'meals.own' => ['required', 'array'], 'meals.guest' => ['nullable', 'array'], 'meals.own.*' => self::meal(), 'meals.guest.*' => self::meal()];
    }

    /** @return array{day: string, own: array<string, int>, guest: array<string, int>} */
    public function values(): array
    {
        return ['day' => $this->validated('day'), 'own' => self::read($this->validated('meals.own')), 'guest' => self::read($this->validated('meals.guest'))];
    }

    public function attributes(): array
    {
        return ['day' => __('mess_meals.fields.day')] + self::mealNames('meals.own.') + self::mealNames('meals.guest.');
    }
}
