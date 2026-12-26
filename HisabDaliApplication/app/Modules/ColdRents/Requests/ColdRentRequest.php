<?php

namespace App\Modules\ColdRents\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** Validation for M61.03 rent: the bill of the season (bill), money before the bill (advance) and giving it back (back); which one is told by the route. Added by hand (batch 37). */
class ColdRentRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may open this form is checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['amount'];
    }

    protected function textFields(): array
    {
        return ['note', 'reason'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['day' => is_string($this->input('day')) ? trim((string) BanglaInput::digits($this->input('day'))) : $this->input('day')]);
    }

    public function rules(): array
    {
        $day = ['required', ...FieldRules::businessDate()];
        $party = ['uuid', Rule::exists('parties', 'id')->where('business_id', CurrentBusiness::id())];
        $account = ['required', ...FieldRules::oneOf(array_keys(MoneyAccounts::options()))];

        return match (true) {
            $this->routeIs('*.bill') => ['form_key' => ['required', 'uuid'], 'season_id' => ['required', 'uuid'], 'party_id' => ['nullable', ...$party], 'day' => $day],
            $this->routeIs('*.back') => ['day' => $day, 'payment_account_id' => $account, 'reason' => ['nullable', ...FieldRules::shortText(200)]],
            default => ['form_key' => ['required', 'uuid'], 'party_id' => ['required', ...$party], 'day' => $day, 'amount' => ['required', ...FieldRules::money()], 'payment_account_id' => $account, 'note' => ['nullable', ...FieldRules::shortText(200)]],
        };
    }

    public function attributes(): array
    {
        return array_map(strval(...), (array) __('cold_rents.fields'));
    }
}
