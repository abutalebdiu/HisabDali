<?php

namespace App\Modules\RentalHandovers\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;

/** M39.02 What the customer pays more, line by line; an empty line is not charged. Added by hand (batch 24). */
class ExtrasRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['amounts.*'];
    }

    protected function textFields(): array
    {
        return ['labels.*'];
    }

    public function rules(): array
    {
        return ['amounts' => ['nullable', 'array', 'max:60'], 'amounts.*' => ['nullable', ...FieldRules::moneyOrZero()], 'labels' => ['nullable', 'array:marks,other'], 'labels.*' => ['nullable', ...FieldRules::shortText(120)]];
    }

    /** @return array<string, int> key => paisa */
    public function amounts(): array
    {
        return array_map(fn ($taka) => Money::toPaisa((string) $taka), array_filter((array) $this->validated('amounts'), fn ($taka) => filled($taka) && (float) $taka > 0));
    }

    /** @return array<string, ?string> */
    public function labels(): array
    {
        return (array) $this->validated('labels');
    }

    public function attributes(): array
    {
        return ['amounts.*' => __('rental_handovers.extras.amount'), 'labels.*' => __('rental_handovers.extras.for')];
    }
}
