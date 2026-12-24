<?php

namespace App\Modules\Family\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;

/** M53.02 Money a member puts into the common purse. Added by hand (batch 32). */
class FamilyGiveRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // permission on the route
    }

    protected function numericFields(): array
    {
        return ['sum'];
    }

    protected function textFields(): array
    {
        return ['words'];
    }

    public function rules(): array
    {
        return [
            'sum' => ['required', ...FieldRules::money()],
            'account' => ['required', 'uuid'],
            'by' => ['nullable', 'uuid'],
            'day' => ['required', ...FieldRules::businessDate()],
            'words' => ['nullable', ...FieldRules::shortText(200)],
            'form_key' => ['nullable', 'uuid'],
        ];
    }

    /** @return array<string, mixed> for FamilyCosts::give() */
    public function values(): array
    {
        $data = $this->validated();

        return ['account' => $data['account'], 'by' => $data['by'] ?? null, 'paisa' => Money::toPaisa((string) $data['sum']), 'day' => $data['day'], 'words' => $data['words'] ?? null, 'key' => $data['form_key'] ?? null];
    }

    public function attributes(): array
    {
        return (array) __('family.fields');
    }
}
