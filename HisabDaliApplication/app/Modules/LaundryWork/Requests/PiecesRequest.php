<?php

namespace App\Modules\LaundryWork\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\LaundryWork\Models\LaundryMove;
use App\Modules\LaundryWork\Support\WorkSteps;
use App\Support\FieldRules;

/** M43.03 Ticked pieces of an order and what happened to them. Added by hand (batch 27). */
class PiecesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['note'];
    }

    public function rules(): array
    {
        return [
            'pieces' => ['required', 'array', 'min:1', 'max:300'], 'pieces.*' => ['uuid'],
            'what' => ['required', ...FieldRules::oneOf([...WorkSteps::ALL, WorkSteps::READY, LaundryMove::MISSING, LaundryMove::DAMAGED, LaundryMove::FOUND])],
            'note' => ['nullable', ...FieldRules::shortText(200)],
        ];
    }

    public function attributes(): array
    {
        return (array) __('laundry_work.fields');
    }

    public function messages(): array
    {
        return ['pieces.required' => __('laundry_work.errors.none')];
    }
}
