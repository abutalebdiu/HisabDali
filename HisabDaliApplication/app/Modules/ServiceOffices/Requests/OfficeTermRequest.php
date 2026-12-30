<?php

namespace App\Modules\ServiceOffices\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;

/** M81.16 Up to how much an office may owe this provider at a time, and the day of the next month it is paid on; both are typed, nothing is proposed. Added by hand (batch 48). */
class OfficeTermRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may do it is asked by the route or the page, and again under the lock.
        return true;
    }

    protected function numericFields(): array
    {
        return ['limit', 'pay_day'];
    }

    public function rules(): array
    {
        return ['limit' => ['required', ...FieldRules::money()], 'pay_day' => ['required', ...FieldRules::count(1, 28)]];
    }

    public function paisa(): int
    {
        return Money::toPaisa((string) $this->validated('limit'));
    }

    public function attributes(): array
    {
        return (array) __('service_offices.fields');
    }
}
