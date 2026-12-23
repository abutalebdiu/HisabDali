<?php

namespace App\Modules\PressSteps\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M46.03 Consent to a proof, the usual advance, what is asked at a delivery. An empty percent = no advance agreed. Added by hand (batch 29). */
class PressWorkSettingsRequest extends FormRequest
{
    public const CHECKS = ['ask', 'refuse', 'off'];

    public function authorize(): bool
    {
        // Checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['advance', 'proof_late_days', 'delivery_late_days'];
    }

    public function rules(): array
    {
        return [
            'proof_check' => ['required', ...FieldRules::oneOf(self::CHECKS)],
            'proof_late_days' => ['required', ...FieldRules::count(1, 60)],
            'advance' => ['nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:100'],
            'advance_warn' => ['nullable', 'boolean', fn (string $k, mixed $v, \Closure $fail) => $v && blank($this->input('advance')) ? $fail(__('press_steps.settings.warn_needs')) : null],
            'ask_due' => ['nullable', 'boolean'],
            'delivery_late_days' => ['required', ...FieldRules::count(1, 60)],
        ];
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        $v = $this->validated();

        return ['proof_check' => $v['proof_check'], 'proof_late_days' => (int) $v['proof_late_days'], 'delivery_late_days' => (int) $v['delivery_late_days'], 'advance_bp' => filled($v['advance'] ?? null) ? (int) round(100 * (float) $v['advance']) : null, 'advance_warn' => (bool) ($v['advance_warn'] ?? false), 'ask_due' => (bool) ($v['ask_due'] ?? false)];
    }

    public function attributes(): array
    {
        return (array) __('press_steps.settings.fields');
    }
}
