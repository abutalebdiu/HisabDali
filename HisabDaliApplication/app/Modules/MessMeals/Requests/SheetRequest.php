<?php

namespace App\Modules\MessMeals\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\MessMeals\Support\MealWords;
use App\Support\FieldRules;

/** M54.02 The sheet of a day as the manager sends it. Added by hand (batch 33). */
class SheetRequest extends FormRequest
{
    use ReadsMeals;

    public function authorize(): bool
    {
        return true; // permission on the route
    }

    protected function numericFields(): array
    {
        return ['meals.*.own.*', 'meals.*.guest.*'];
    }

    public function rules(): array
    {
        return ['day' => ['required', ...FieldRules::businessDate()], 'meals' => ['nullable', 'array', 'max:200'], 'meals.*.own' => ['nullable', 'array'], 'meals.*.guest' => ['nullable', 'array'],
            'meals.*.own.*' => self::meal(), 'meals.*.guest.*' => self::meal(), 'was' => ['nullable', 'string', 'max:200000'],
            // The last box of the form: missing when the server cut off a form that is too long.
            'end' => ['required']];
    }

    /** @return array{0: string, 1: array<string, mixed>, 2: array<string, mixed>} day, what the sheet says, what it showed */
    public function values(): array
    {
        $said = [];

        foreach ((array) $this->validated('meals', []) as $id => $boxes) {
            $said[(string) $id] = ['own' => self::read($boxes['own'] ?? null), 'guest' => self::read($boxes['guest'] ?? null)];
        }

        return [$this->validated('day'), $said, MealWords::wasAgain($this->validated('was'))];
    }

    public function messages(): array
    {
        return ['end.required' => __('mess_meals.errors.form_long')];
    }

    public function attributes(): array
    {
        return ['day' => __('mess_meals.fields.day')] + self::mealNames('meals.*.own.') + self::mealNames('meals.*.guest.');
    }
}
