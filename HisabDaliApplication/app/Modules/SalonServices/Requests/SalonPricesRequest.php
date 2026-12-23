<?php

namespace App\Modules\SalonServices\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;

/** M42.01 Prices of many services at once: prices[service id] in taka, empty = none written. Added by hand (batch 26). */
class SalonPricesRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['prices.*'];
    }

    public function rules(): array
    {
        return ['prices' => ['present', 'array', 'max:500'], 'prices.*' => ['nullable', ...FieldRules::moneyOrZero(), 'max:9999999.99']];
    }

    /** @return array<string, int|null> service id => paisa */
    public function prices(): array
    {
        return collect((array) $this->validated('prices'))->filter(fn ($v, $id) => \Illuminate\Support\Str::isUuid($id))
            ->map(fn ($v) => $v === null ? null : Money::toPaisa((string) $v))->all();
    }

    public function attributes(): array
    {
        return ['prices.*' => __('salon_services.fields.price')];
    }
}
