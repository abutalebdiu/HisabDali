<?php

namespace App\Modules\PressProofs\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\PressProofs\Models\PressProof;
use App\Support\FieldRules;

/** M46.03 A proof that was shown to the customer. Added by hand (batch 29). */
class ProofRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked on the route (permission middleware).
        return true;
    }

    protected function textFields(): array
    {
        return ['what', 'file_place'];
    }

    public function rules(): array
    {
        return ['form_key' => ['required', 'uuid'], 'shown_on' => ['required', ...FieldRules::businessDate()], 'way' => ['required', ...FieldRules::oneOf(PressProof::WAYS)], 'what' => ['nullable', ...FieldRules::shortText(300)], 'file_place' => ['nullable', ...FieldRules::shortText(200)]];
    }

    public function attributes(): array
    {
        return (array) __('press_proofs.fields');
    }
}
