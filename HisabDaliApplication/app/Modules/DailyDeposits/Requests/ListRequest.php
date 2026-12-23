<?php

namespace App\Modules\DailyDeposits\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\DailyDeposits\Support\DailySettings;
use App\Support\FieldRules;
use Illuminate\Support\Str;

/**
 * M38.02 The list of a day, sent whole. Only its shape is checked here: an
 * amount that is no amount is said on its own row, and does not lose the
 * others (amounts() and Deposits::many). Added by hand (batch 21).
 */
class ListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['day', 'rows.*.amount', 'rows.*.seen'];
    }

    protected function textFields(): array
    {
        return ['late_reason'];
    }

    public function rules(): array
    {
        return [
            'day' => ['required', ...FieldRules::businessDate()],
            'late_reason' => ['nullable', ...FieldRules::shortText((int) DailySettings::get('note'))],
            'rows' => ['required', 'array', 'max:'.(int) DailySettings::get('rows_max')],
            'rows.*' => ['array'],
            'rows.*.amount' => ['nullable', 'string', 'max:30'],
            'rows.*.account_id' => ['nullable', 'string', 'max:36'],
            'rows.*.key' => ['nullable', 'string', 'max:36'],
            'rows.*.seen' => ['nullable', 'string', 'max:20'],
        ];
    }

    /** Rows with something typed in: id of the day row => what was typed. @return array<string, array<string, mixed>> */
    public function typedRows(): array
    {
        return array_filter((array) $this->validated('rows'), fn ($r, $id) => Str::isUuid($id) && trim((string) ($r['amount'] ?? '')) !== '', ARRAY_FILTER_USE_BOTH);
    }

    public function attributes(): array
    {
        return (array) __('daily_deposits.fields');
    }
}
