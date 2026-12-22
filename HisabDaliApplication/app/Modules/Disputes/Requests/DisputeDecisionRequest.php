<?php

namespace App\Modules\Disputes\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Disputes\Models\Dispute;
use App\Modules\Disputes\Support\DisputeSettings;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;

/** M20.02 HisabDali's decision and the words both sides read. Added by hand (batch 16). */
class DisputeDecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['amount'];
    }

    protected function textFields(): array
    {
        return ['note'];
    }

    public function rules(): array
    {
        [$min, $max] = (array) DisputeSettings::get('note');

        return [
            'decision' => ['required', ...FieldRules::oneOf(Dispute::DECISIONS)],
            'amount' => ['nullable', 'required_if:decision,'.Dispute::PART, ...FieldRules::money()],
            'way_back_by' => ['nullable', 'required_if:decision,'.Dispute::RETURN, ...FieldRules::oneOf(['seller', 'buyer'])],
            'note' => ['required', 'string', 'min:'.$min, 'max:'.min(1000, $max)],
        ];
    }

    public function messages(): array
    {
        return ['amount.required_if' => __('dispute.errors.how_much'), 'way_back_by.required_if' => __('dispute.errors.way_back')];
    }

    public function paisa(): ?int
    {
        return $this->validated('decision') === Dispute::PART ? Money::toPaisa((string) $this->validated('amount')) : null;
    }

    public function attributes(): array
    {
        return (array) __('dispute.fields');
    }
}
