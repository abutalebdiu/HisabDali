<?php

namespace App\Modules\RentCharges\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Meters\Support\MeterSettings;
use App\Modules\RentCharges\Models\RentCharge;
use App\Modules\Stock\Support\Num;
use App\Support\FieldRules;

/** M55.04 A sub-meter for a unit: few questions; the rest is on the page of the meters (M13.14). Added by hand (batch 34). */
class RentMeterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // permission on the route
    }

    protected function numericFields(): array
    {
        return ['unit_price', 'fixed_charge', 'vat_percent', 'first'];
    }

    protected function textFields(): array
    {
        return ['meter_no'];
    }

    public function rules(): array
    {
        return [
            'unit' => ['required', 'uuid'],
            'kind' => ['required', ...FieldRules::oneOf(array_keys(RentCharge::METERED))],
            'meter_no' => ['nullable', 'string', 'max:'.MeterSettings::get('meter_no_max'), 'regex:/^[A-Za-z0-9\-\/]+$/'],
            'parent_meter_id' => ['nullable', 'uuid'],
            'unit_price' => ['required', ...FieldRules::rate()],
            'fixed_charge' => ['nullable', ...FieldRules::moneyOrZero()],
            'vat_percent' => ['nullable', ...FieldRules::percent()],
            'first' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:99999999999'],
            'first_on' => ['required_with:first', 'nullable', ...FieldRules::businessDate()],
            'from_month' => ['required', 'date_format:Y-m'],
            'split' => ['nullable', ...FieldRules::oneOf(RentCharge::SPLITS)],
        ];
    }

    /** @return array<string, mixed> for Meters::save() */
    public function meter(): array
    {
        $v = $this->validated();

        return ['meter_no' => $v['meter_no'] ?? null, 'parent_meter_id' => $v['parent_meter_id'] ?? null, 'unit_price' => Num::format(Num::parse((string) $v['unit_price'], Num::RATE), Num::RATE), 'fixed_charge_paisa' => filled($v['fixed_charge'] ?? null) ? Num::parse((string) $v['fixed_charge'], 2) : 0, 'vat_percent' => filled($v['vat_percent'] ?? null) ? Num::format(Num::parse((string) $v['vat_percent'], 2), 2) : '0.00'];
    }

    public function messages(): array
    {
        return ['meter_no.regex' => __('meters.errors.meter_no_format')];
    }

    public function attributes(): array
    {
        return (array) __('rent_charges.fields');
    }
}
