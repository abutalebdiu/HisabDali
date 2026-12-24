<?php

namespace App\Modules\Family\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Family\Support\FamilyCosts;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;

/** M53.02 A cost of the family; who may write what is asked by Support\FamilyCosts. Added by hand (batch 32). */
class FamilyCostRequest extends FormRequest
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
            'head' => ['required', 'uuid'],
            'day' => ['required', ...FieldRules::businessDate()],
            'from' => ['required', 'string', 'max:40'],
            'pocket_of' => ['nullable', 'uuid'],
            'words' => ['nullable', ...FieldRules::shortText(200)],
            'form_key' => ['nullable', 'uuid'],
            // family_for is read by FamilyCosts::readFor.
        ];
    }

    /** @return array<string, mixed> for FamilyCosts::cost() */
    public function values(?string $for): array
    {
        $data = $this->validated();

        return ['head' => $data['head'], 'paisa' => Money::toPaisa((string) $data['sum']), 'day' => $data['day'], 'from' => $data['from'], 'pocket_of' => $data['from'] === FamilyCosts::POCKET ? ($data['pocket_of'] ?? null) : null,
            'words' => $data['words'] ?? null, 'key' => $data['form_key'] ?? null, 'for' => $for];
    }

    public function attributes(): array
    {
        return (array) __('family.fields');
    }
}
