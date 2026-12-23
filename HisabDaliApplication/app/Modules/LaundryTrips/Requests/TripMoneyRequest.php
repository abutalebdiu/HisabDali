<?php

namespace App\Modules\LaundryTrips\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M43.04 The counter takes the money of a trip. Added by hand (batch 27). */
class TripMoneyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['amount'];
    }

    protected function mobileFields(): array
    {
        return ['new_mobile'];
    }

    protected function textFields(): array
    {
        return ['new_name', 'override_reason'];
    }

    public function rules(): array
    {
        return [
            'amount' => ['required', ...FieldRules::moneyOrZero()], 'form_key' => ['required', 'uuid'],
            'account_id' => ['required', 'uuid', Rule::exists('accounts', 'id')->where('business_id', CurrentBusiness::id())->where('is_payment_account', true)->where('status', 'active')],
            'new_name' => ['nullable', ...FieldRules::personName()], 'new_mobile' => ['nullable', ...FieldRules::mobile()], 'override_reason' => ['nullable', ...FieldRules::shortText(200)],
        ];
    }

    public function paisa(): int
    {
        return Money::toPaisa((string) $this->validated('amount'));
    }

    public function attributes(): array
    {
        return (array) __('laundry_trips.fields');
    }
}
