<?php

namespace App\Modules\VehicleIncidents\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Ledger\Support\Money;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M37.06 What the three small forms of money on the page of an incident share: their boxes begin with a word of their own, so an error stands by the right one. Added by hand (batch 24). */
abstract class IncidentMoneyRequest extends FormRequest
{
    /** cost, share or back. */
    abstract protected function box(): string;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return [$this->box().'_amount'];
    }

    protected function textFields(): array
    {
        return [$this->box().'_note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $day = $this->box().'_day';
        $this->merge([$day => is_string($this->input($day)) ? trim((string) BanglaInput::digits($this->input($day))) : $this->input($day)]);
    }

    public function rules(): array
    {
        $b = $this->box();

        return [$b.'_amount' => ['required', ...FieldRules::money()], $b.'_day' => ['required', ...FieldRules::businessDate()], $b.'_note' => ['nullable', ...FieldRules::shortText(200)], $b.'_key' => ['required', 'uuid']];
    }

    /** @return array<string, mixed> amount (paisa), day, note, key and what else the form has, without the word they begin with */
    public function details(): array
    {
        $out = [];

        foreach ($this->validated() as $key => $value) {
            $out[substr($key, strlen($this->box()) + 1)] = $value;
        }

        return ['amount' => Money::toPaisa((string) $out['amount'])] + $out;
    }

    /** @return list<mixed> */
    protected function account(): array
    {
        return ['required', ...FieldRules::oneOf(array_map('strval', array_keys(MoneyAccounts::options())))];
    }

    /** @return list<mixed> */
    protected function party(bool $needed): array
    {
        return [$needed ? 'required' : 'nullable', 'uuid', Rule::exists('parties', 'id')->where('business_id', CurrentBusiness::id())];
    }

    public function attributes(): array
    {
        return (array) __('vehicle_incidents.fields');
    }
}
