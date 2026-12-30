<?php

namespace App\Modules\Hatchery\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M85.05 A round is over; one that gave nothing needs a word why. Added by hand (batch 47). */
class HatchFinishRequest extends FormRequest
{
    use ReadsHatch;

    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['finish_note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->readDays(['finished_on']);
    }

    public function rules(): array
    {
        return ['finished_on' => ['required', ...FieldRules::businessDate()], 'finish_note' => ['nullable', ...FieldRules::shortText(200)]];
    }
}
