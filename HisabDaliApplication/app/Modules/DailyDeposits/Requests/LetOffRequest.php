<?php

namespace App\Modules\DailyDeposits\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\DailyDeposits\Models\DailyLetOff;
use App\Modules\DailyDeposits\Support\DailySettings;
use App\Modules\Ledger\Support\Money;
use App\Support\Access\Access;
use App\Support\FieldRules;

/** M38.04 A driver let off, or a due given up, on his own page. Each kind has a right of its own. Added by hand (batch 22). */
class LetOffRequest extends FormRequest
{
    public function authorize(): bool
    {
        $kind = $this->input('kind');

        return ! is_string($kind) || ! in_array($kind, DailyLetOff::KINDS, true) || Access::allows('transport.collection.'.$kind.'.create');
    }

    protected function numericFields(): array
    {
        return ['let_amount', 'let_day'];
    }

    protected function textFields(): array
    {
        return ['why', 'let_late'];
    }

    public function rules(): array
    {
        $note = (int) DailySettings::get('note');

        return [
            'kind' => ['required', ...FieldRules::oneOf(DailyLetOff::KINDS)],
            // A day of his, or empty for old arrears.
            'for' => ['nullable', 'uuid'],
            'vehicle' => ['nullable', 'uuid'],
            'let_amount' => ['required', ...FieldRules::money()],
            'let_day' => ['required', ...FieldRules::businessDate()],
            'why' => ['required', 'min:'.(int) DailySettings::get('reason_min'), ...FieldRules::shortText($note)],
            'let_late' => ['nullable', ...FieldRules::shortText($note)],
            'let_key' => ['required', 'uuid'],
        ];
    }

    /** @return array{kind: string, amount: int, day: string, reason: string, late_reason: ?string, row: ?string, asset_id: ?string, key: string} */
    public function values(): array
    {
        return ['kind' => (string) $this->validated('kind'), 'amount' => Money::toPaisa((string) $this->validated('let_amount')), 'day' => (string) $this->validated('let_day'), 'reason' => (string) $this->validated('why'),
            'late_reason' => $this->validated('let_late'), 'row' => $this->validated('for'), 'asset_id' => $this->validated('vehicle'), 'key' => (string) $this->validated('let_key')];
    }

    public function attributes(): array
    {
        return (array) __('daily_arrears.fields');
    }
}
