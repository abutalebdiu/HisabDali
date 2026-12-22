<?php

namespace App\Modules\DailyDeposits\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\DailyDeposits\Models\DailyDay;
use App\Modules\DailyDeposits\Support\DailySettings;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;

/** M38.01 First targets of drivers who have none, several in one go. Added by hand (batch 21). */
class ManyTargetsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['from', 'rows.*.amount'];
    }

    public function rules(): array
    {
        return [
            'from' => ['required', ...FieldRules::planDate()],
            'rows' => ['required', 'array', 'max:'.(int) DailySettings::get('rows_max')],
            'rows.*' => ['array'],
            'rows.*.mode' => ['required', ...FieldRules::oneOf([DailyDay::FIXED, DailyDay::VARIABLE])],
            'rows.*.amount' => ['nullable', ...FieldRules::money()],
        ];
    }

    /** Rows somebody filled in: an amount, or "what he brings". @return array<string, array{mode: string, amount: ?int}> by id of the duty */
    public function chosen(): array
    {
        $out = [];

        foreach ((array) $this->validated('rows') as $id => $row) {
            if (filled($row['amount'] ?? null) || $row['mode'] === DailyDay::VARIABLE) {
                $out[(string) $id] = ['mode' => $row['mode'], 'amount' => blank($row['amount'] ?? null) ? null : Money::toPaisa((string) $row['amount'])];
            }
        }

        return $out;
    }

    public function attributes(): array
    {
        return ['rows.*.amount' => __('daily_targets.fields.amount')] + (array) __('daily_targets.fields');
    }
}
