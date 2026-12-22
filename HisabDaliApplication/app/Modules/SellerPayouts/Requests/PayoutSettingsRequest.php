<?php

namespace App\Modules\SellerPayouts\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M18.08, M18.11 The settings of payouts, with a reason for the audit. Added by hand (batch 16). */
class PayoutSettingsRequest extends FormRequest
{
    public const SWITCHES = ['two_people', 'auto_make', 'offset_dues'];

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['min_taka', 'wait_hours'];
    }

    protected function textFields(): array
    {
        return ['change_reason'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(array_combine(self::SWITCHES, array_map($this->boolean(...), self::SWITCHES)));
    }

    public function rules(): array
    {
        return array_fill_keys(self::SWITCHES, ['required', 'boolean']) + [
            'min_taka' => ['required', ...FieldRules::count(0, 100000)],
            'wait_hours' => ['required', ...FieldRules::count(0, 720)],
            'change_reason' => ['required', ...FieldRules::shortText(200), 'min:3'],
        ];
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        return ['min_taka' => (int) $this->validated('min_taka'), 'wait_hours' => (int) $this->validated('wait_hours')] + array_map(boolval(...), $this->safe()->only(self::SWITCHES));
    }

    public function attributes(): array
    {
        return (array) __('seller_payout.settings.fields');
    }
}
