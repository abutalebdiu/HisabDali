<?php

namespace App\Modules\GarageBills\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\GarageJobs\Support\Settings;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;

/** M84.03 One part that was bought elsewhere is put right, or was taken back to the shop. Added by hand (batch 47). */
class OutsidePartRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['qty', 'cost'];
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    public function rules(): array
    {
        return ['reason' => ['required', 'min:3', ...FieldRules::shortText(200)], 'qty' => ['nullable', ...FieldRules::quantity()], 'cost' => ['nullable', ...FieldRules::money(), 'max:'.Settings::get('price_max_taka')], 'drop' => ['nullable', 'boolean']];
    }

    public function cost(): int
    {
        return filled($this->validated('cost')) ? Money::toPaisa((string) $this->validated('cost')) : 0;
    }

    public function attributes(): array
    {
        return (array) __('garage_bills.fields');
    }
}
