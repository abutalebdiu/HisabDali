<?php

namespace App\Modules\Commission\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Commission\Support\CommissionSettings;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;

/** M18.05 The admin puts a seller's account right: more or less, how much and why. Added by hand (batch 14). */
class LedgerAdjustmentRequest extends FormRequest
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
        return ['reason'];
    }

    public function rules(): array
    {
        [$min, $max] = (array) CommissionSettings::get('reason');

        return [
            'direction' => ['required', ...FieldRules::oneOf(['more', 'less'])],
            'amount' => ['required', ...FieldRules::money()],
            'reason' => ['required', ...FieldRules::shortText($max), 'min:'.$min],
        ];
    }

    public function paisa(): int
    {
        return Money::toPaisa((string) $this->validated('amount')) * ($this->validated('direction') === 'more' ? 1 : -1);
    }

    public function attributes(): array
    {
        return __('seller_dues.adjust.fields');
    }
}
