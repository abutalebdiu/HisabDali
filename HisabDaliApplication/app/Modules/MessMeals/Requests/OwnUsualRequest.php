<?php

namespace App\Modules\MessMeals\Requests;

use App\Http\Requests\FormRequest;

/** M54.02 The ordinary meals of a member, set by himself. Added by hand (batch 33). */
class OwnUsualRequest extends FormRequest
{
    use ReadsMeals;

    public function authorize(): bool
    {
        return true; // permission on the route
    }

    protected function numericFields(): array
    {
        return ['usual.*'];
    }

    public function rules(): array
    {
        return ['usual' => ['required', 'array'], 'usual.*' => self::meal()];
    }

    /** @return array<string, int> */
    public function values(): array
    {
        return self::read($this->validated('usual'));
    }

    public function attributes(): array
    {
        return self::mealNames('usual.');
    }
}
