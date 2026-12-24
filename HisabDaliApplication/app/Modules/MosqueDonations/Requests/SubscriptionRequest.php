<?php

namespace App\Modules\MosqueDonations\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\RegularDues\Support\DuePlans;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M48.02 A new subscription, or another sum or rhythm of one that is there. Added by hand (batch 30). */
class SubscriptionRequest extends FormRequest
{
    use AsksWho;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['amount', 'opening'];
    }

    protected function mobileFields(): array
    {
        return ['mobile'];
    }

    protected function textFields(): array
    {
        return ['name', 'village'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->tidyWho();
    }

    private function isNew(): bool
    {
        return $this->routeIs('panel.mosque_donations.subscriptions.store');
    }

    public function rules(): array
    {
        return ($this->isNew() ? $this->whoRules(false) : []) + [
            'amount' => ['required', ...FieldRules::money()],
            'freq' => ['required', Rule::in(DuePlans::FREQS)],
            'from' => ['required', ...FieldRules::planDate()],
            'opening' => $this->isNew() ? ['nullable', ...FieldRules::moneyOrZero()] : ['exclude'],
        ];
    }

    public function attributes(): array
    {
        return (array) __('mosque_donations.fields');
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        return ['paisa' => Money::toPaisa((string) $this->validated('amount')), 'opening_paisa' => Money::toPaisa((string) ($this->validated('opening') ?? '0'))] + $this->safe()->except(['amount', 'opening']);
    }
}
