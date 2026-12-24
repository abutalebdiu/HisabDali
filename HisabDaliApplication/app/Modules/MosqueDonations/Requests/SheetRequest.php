<?php

namespace App\Modules\MosqueDonations\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

/**
 * M48.02 The collecting sheet: amount[party], or the box full[party] ticked,
 * which holds the sum that was proposed; seen[party] = what had come from
 * this person when the sheet was opened. Added by hand (batch 30).
 */
class SheetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['amount.*'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['amount' => array_filter((array) $this->input('amount'), fn ($v) => is_string($v) && trim($v) !== '' && preg_match('/^0+(\.0+)?$/', $v) !== 1)]);
    }

    public function rules(): array
    {
        return [
            'amount' => ['array'],
            'amount.*' => FieldRules::money(),
            'full' => ['array'],
            'full.*' => ['integer', 'min:1', 'max:99999999999999'],
            'seen' => ['array'],
            'seen.*' => ['integer', 'min:-99999999999999', 'max:99999999999999'],
            'account_id' => ['required', 'uuid'],
            'fund_id' => ['nullable', 'uuid'],
            'day' => ['required', ...FieldRules::businessDate()],
            'form_key' => ['required', 'uuid'],
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [fn (Validator $v) => $v->errors()->isEmpty() && $this->input('amount') === [] && blank($this->input('full')) && $v->errors()->add('form', __('mosque_donations.errors.sheet_empty'))];
    }

    public function attributes(): array
    {
        return ['amount.*' => __('mosque_donations.fields.amount')] + (array) __('mosque_donations.fields');
    }

    /** Persons with a sum; a typed sum goes before the ticked one. @return array<string, array{paisa: int, seen: int}> */
    public function people(): array
    {
        $out = [];

        foreach ((array) $this->input('full') as $id => $paisa) {
            $out[(string) $id] = (int) $paisa;
        }

        foreach ((array) $this->validated('amount') as $id => $taka) {
            $out[(string) $id] = Money::toPaisa((string) $taka);
        }

        foreach ($out as $id => $paisa) {
            $out[$id] = ['paisa' => $paisa, 'seen' => (int) ($this->input('seen.'.$id) ?? 0)];
        }

        return array_filter($out, fn ($id) => Str::isUuid((string) $id), ARRAY_FILTER_USE_KEY);
    }
}
