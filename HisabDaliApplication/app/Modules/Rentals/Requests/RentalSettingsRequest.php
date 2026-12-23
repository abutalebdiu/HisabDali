<?php

namespace App\Modules\Rentals\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Rentals\Support\RentalSettings;
use App\Support\FieldRules;

/** M39.01 The rules of a business for renting out. Added by hand (batch 24). */
class RentalSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['gap_minutes', 'half_hours', 'advance_percent'];
    }

    protected function textFields(): array
    {
        return ['bill_note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['notice' => $this->boolean('notice')]);
    }

    public function rules(): array
    {
        return [
            'gap_minutes' => ['required', ...FieldRules::count(0, (int) RentalSettings::get('gap_max'))], 'half_hours' => ['required', ...FieldRules::count(1, (int) RentalSettings::get('half_hours_max'))], 'advance_percent' => ['required', ...FieldRules::count(0, 100)],
            'fuel_by' => ['required', ...FieldRules::oneOf(RentalSettings::FUEL_BY)], 'paper' => ['required', ...FieldRules::oneOf(RentalSettings::PAPERS)], 'bill_note' => ['nullable', ...FieldRules::shortText(200)], 'notice' => ['boolean'],
        ];
    }

    /** @return array<string, int|string|null> */
    public function values(): array
    {
        $v = $this->validated();

        return ['gap_minutes' => (int) $v['gap_minutes'], 'half_hours' => (int) $v['half_hours'], 'advance_percent' => (int) $v['advance_percent'], 'notice' => (int) $v['notice'], 'fuel_by' => $v['fuel_by'], 'paper' => $v['paper'], 'bill_note' => blank($v['bill_note'] ?? null) ? null : $v['bill_note']];
    }

    public function attributes(): array
    {
        return (array) __('rentals.settings.fields');
    }
}
