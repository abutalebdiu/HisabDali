<?php

namespace App\Modules\MessMeals\Requests;

use App\Modules\Mess\Support\Mess;
use App\Modules\Mess\Support\MessSettings;
use App\Modules\MessMeals\Support\MealWords;
use Closure;

/** M54.02 Boxes with a number of meals: ½, ১½ and 0.5 are all right, by halves, 0 to the most allowed. Added by hand (batch 33). */
trait ReadsMeals
{
    protected function prepareForValidation(): void
    {
        $put = [];

        foreach (['meals', 'usual'] as $key) {
            if (is_array($this->input($key))) {
                $all = $this->input($key);
                array_walk_recursive($all, function (&$v) {
                    $v = is_string($v) && preg_match('/^\s*([0-9০-৯]*)\s*½\s*$/u', $v, $m) === 1 ? ($m[1] === '' ? '0' : $m[1]).'.5' : $v;
                });
                $put[$key] = $all;
            }
        }

        $put === [] || $this->merge($put);
        parent::prepareForValidation();
    }

    /** @return list<mixed> */
    protected static function meal(): array
    {
        $most = intdiv((int) MessSettings::get('meals_max'), 100);

        return ['nullable', 'numeric', 'min:0', 'max:'.$most, function (string $attribute, mixed $value, Closure $fail) {
            is_numeric($value) && (int) round((float) $value * 100) !== intdiv((int) round((float) $value * 100), 50) * 50 && $fail(__('mess_meals.errors.halves'));
        }];
    }

    /** Boxes of one person as hundredths; an empty box is 0, one that did not come is left out. @return array<string, int> */
    protected static function read(mixed $boxes): array
    {
        $out = [];

        foreach (Mess::MEALS as $kind) {
            if (is_array($boxes) && array_key_exists($kind, $boxes)) {
                $out[$kind] = MealWords::read($boxes[$kind]);
            }
        }

        return $out;
    }

    /** @return array<string, string> */
    protected static function mealNames(string $prefix): array
    {
        $out = [];

        foreach (Mess::MEALS as $kind) {
            $out[$prefix.$kind] = (string) __('mess.meals.'.$kind);
        }

        return $out;
    }
}
