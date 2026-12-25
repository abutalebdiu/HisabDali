<?php

namespace App\Modules\RentBills\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\Properties\Support\RentSettings;
use App\Support\FieldRules;

/** M55.03 Money from a tenant; letting off a rest (a reason, no account). Added by hand (batch 34). */
class TakeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // permission on the route
    }

    protected function numericFields(): array
    {
        return ['sum'];
    }

    protected function textFields(): array
    {
        return ['words'];
    }

    public function rules(): array
    {
        $off = $this->routeIs('panel.rent_dues.let_off.store');

        return [
            'sum' => ['required', ...FieldRules::money(), 'max:'.RentSettings::get('rent_max')],
            'day' => ['required', ...FieldRules::businessDate()],
            'form_key' => ['required', 'uuid'],
            'words' => $off ? ['required', 'string', 'min:3', ...FieldRules::shortText(200)] : ['nullable', ...FieldRules::shortText(200)],
            ...($off ? [] : ['tenancy' => ['required', 'uuid'], 'account_id' => ['required', 'uuid'], 'whole' => ['nullable', 'boolean']]),
        ];
    }

    public function paisa(): int
    {
        return Money::toPaisa((string) $this->validated('sum'));
    }

    /** @return array<string, mixed> for RentEntries */
    public function values(): array
    {
        $v = $this->validated();

        return array_filter(['day' => $v['day'], 'words' => $v['words'] ?? null, 'form_key' => $v['form_key'], 'account_id' => isset($v['account_id']) ? strtolower($v['account_id']) : null, 'whole' => $this->boolean('whole') ? true : null], fn ($x) => $x !== null);
    }

    public function attributes(): array
    {
        return array_replace((array) __('rent_bills.fields'), $this->routeIs('panel.rent_dues.let_off.store') ? ['words' => __('rent_bills.fields.reason')] : []);
    }
}
