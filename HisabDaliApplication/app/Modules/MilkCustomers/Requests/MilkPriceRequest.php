<?php

namespace App\Modules\MilkCustomers\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;

/** M58.05 A new price of a litre from a day on; of a customer it may also be "the usual price again". Added by hand (batch 36). */
class MilkPriceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['price'];
    }

    public function rules(): array
    {
        $usual = $this->route('customer') !== null && $this->boolean('usual');

        return [
            'usual' => ['nullable', 'boolean'],
            'price' => $usual ? ['nullable'] : ['required', ...FieldRules::money(), 'max:100000'],
            'from_on' => ['required', ...FieldRules::planDate()],
        ];
    }

    public function paisa(): ?int
    {
        return $this->route('customer') !== null && $this->boolean('usual') ? null : Money::toPaisa((string) $this->validated('price'));
    }

    public function attributes(): array
    {
        return array_map(strval(...), (array) __('milk_customers.fields'));
    }
}
