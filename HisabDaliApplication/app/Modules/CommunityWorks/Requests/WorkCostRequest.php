<?php

namespace App\Modules\CommunityWorks\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;

/** M50.04, M51.03 The short form of a cost on a work. Added by hand (batch 31). */
class WorkCostRequest extends FormRequest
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
        return ['words'];
    }

    public function rules(): array
    {
        return [
            'form_key' => ['required', 'uuid'],
            'amount' => ['required', ...FieldRules::money()],
            'day' => ['required', ...FieldRules::businessDate()],
            'heading_id' => ['required', 'uuid'],
            'account_id' => ['required', 'uuid'],
            'fund_id' => ['nullable', 'uuid'],
            'party_id' => ['nullable', 'uuid'],
            'words' => ['nullable', ...FieldRules::shortText(300)],
        ];
    }

    public function attributes(): array
    {
        return (array) __('community_works.fields');
    }

    /** @return array<string, mixed> */
    public function details(): array
    {
        $v = $this->validated();

        return array_diff_key($v, ['amount' => 1]) + ['paisa' => Money::toPaisa((string) $v['amount'])];
    }
}
