<?php

namespace App\Modules\RentAdvances\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\Properties\Support\RentSettings;
use App\Support\FieldRules;

/** M55.05 Money of an advance, using it for rent, undoing, what stood before, and the last account of a tenant. Added by hand (batch 34). */
class RentAdvanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['amount', 'now', 'before_advance', 'before_due'];
    }

    protected function textFields(): array
    {
        return ['words', 'reason'];
    }

    public function rules(): array
    {
        $most = 'max:'.(int) RentSettings::get('rent_max');
        $zero = ['nullable', ...FieldRules::moneyOrZero(), $most];
        $common = ['day' => ['required', ...FieldRules::businessDate()], 'words' => ['nullable', ...FieldRules::shortText(200)], 'form_key' => ['required', 'uuid']];

        return match (true) {
            $this->routeIs('panel.rent_advances.undo.store') => ['reason' => ['required', ...FieldRules::shortText(200)]],
            $this->routeIs('panel.rent_advances.start') => ['before_advance' => $zero, 'before_due' => $zero],
            $this->routeIs('panel.rent_advances.settle.store') => $common + ['due' => ['required', 'integer'], 'held' => ['required', 'integer'],
                // An emptied box is no word for "all of it": the sum is written, 0 when nothing is paid now.
                'now' => $this->has('now') ? ['required', ...array_slice($zero, 1)] : $zero, 'account_id' => ['nullable', 'uuid']],
            $this->routeIs('panel.rent_advances.use') => $common + ['amount' => ['required', ...FieldRules::money(), $most]],
            default => $common + ['amount' => ['required', ...FieldRules::money(), $most], 'account_id' => ['required', 'uuid']],
        };
    }

    public function paisa(string $key): ?int
    {
        return $this->validated($key) === null ? null : Money::toPaisa((string) $this->validated($key));
    }

    public function attributes(): array
    {
        return (array) __('rent_advances.fields');
    }
}
