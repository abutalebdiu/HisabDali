<?php

namespace App\Modules\PressProofs\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\PressProofs\Models\PressProof;
use App\Support\FieldRules;

/** M46.03 What the customer said about a proof. Who and what are asked by Proofs. Added by hand (batch 29). */
class ProofAnswerRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked on the route (permission middleware).
        return true;
    }

    protected function textFields(): array
    {
        return ['answer_by', 'answer'];
    }

    public function rules(): array
    {
        return ['state' => ['required', ...FieldRules::oneOf([PressProof::AGREED, PressProof::CHANGE])], 'answered_on' => ['required', ...FieldRules::businessDate()], 'answer_by' => ['nullable', ...FieldRules::shortText(100)], 'answer' => ['nullable', 'string', 'max:500']];
    }

    public function attributes(): array
    {
        return (array) __('press_proofs.fields');
    }
}
