<?php

namespace App\Modules\MessMeals\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\MessMeals\Support\MealWords;
use App\Support\FieldRules;

/** M54.02 A week of meals in one sheet: day, member, kind; without guests. Added by hand (batch 33). */
class WeekRequest extends FormRequest
{
    use ReadsMeals;

    public function authorize(): bool
    {
        return true; // permission on the route
    }

    protected function numericFields(): array
    {
        return ['meals.*.*.*'];
    }

    public function rules(): array
    {
        return ['days' => ['nullable', 'array', 'max:7'], 'days.*' => FieldRules::businessDate(), 'meals' => ['nullable', 'array', 'max:7'], 'meals.*' => ['array', 'max:200'], 'meals.*.*' => ['array'], 'meals.*.*.*' => self::meal(),
            'was' => ['nullable', 'string', 'max:200000'], 'end' => ['required']];
    }

    /** Days that are ticked, or in which something was changed. @return array{0: array<string, mixed>, 1: array<string, mixed>} */
    public function values(): array
    {
        $was = [];

        foreach ((array) json_decode((string) $this->validated('was'), true) as $day => $some) {
            $was[(string) $day] = MealWords::wasAgain(json_encode($some));
        }

        $ticked = array_flip((array) $this->validated('days', []));
        $days = array_fill_keys(array_keys($ticked), []);

        foreach ((array) $this->validated('meals', []) as $day => $people) {
            $day = (string) $day;

            if (preg_match('/^\d{4}-\d\d-\d\d$/', $day) !== 1) {
                continue;
            }

            foreach ($people as $id => $boxes) {
                $own = self::read($boxes);

                // An empty or untouched box of a day without a tick says nothing.
                if (isset($ticked[$day]) || array_diff_assoc($own, $was[$day][(string) $id]['own'] ?? $own) !== []) {
                    $days[$day][(string) $id] = ['own' => $own];
                }
            }
        }

        return [$days, $was];
    }

    public function messages(): array
    {
        return ['end.required' => __('mess_meals.errors.form_long')];
    }

    public function attributes(): array
    {
        return self::mealNames('meals.*.*.');
    }
}
