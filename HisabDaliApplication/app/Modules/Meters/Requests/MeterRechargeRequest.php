<?php

namespace App\Modules\Meters\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Meters\Support\MeterSettings;
use App\Modules\Stock\Support\Num;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/**
 * Validation for an M13.14 prepaid recharge (SRS R1 Part 7 §7.5 recharge
 * fields). Added by hand: amount 0.01 or more, units added optional, a
 * business date, an active payment account of the business, the token
 * number of digits and "-" after Bangla digits are turned into English.
 * Whether the meter is an active prepaid one is checked in
 * MeterReadings::recharge.
 */
class MeterRechargeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['amount', 'units_added'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        $token = $this->input('token_no');
        if (is_string($token)) {
            $this->merge(['token_no' => preg_replace('/\s+/u', '', (string) BanglaInput::digits($token))]);
        }
    }

    public function rules(): array
    {
        $max = (int) MeterSettings::get('token_no_max');

        return [
            'amount' => ['required', ...FieldRules::money()],
            'units_added' => ['nullable', ...FieldRules::quantity()],
            'recharged_on' => ['required', ...FieldRules::businessDate()],
            'payment_account_id' => ['required', 'uuid', Rule::exists('accounts', 'id')->where('business_id', CurrentBusiness::id())
                ->where('status', 'active')->where('is_payment_account', true)->where('is_hidden', false)],
            'token_no' => ['nullable', 'string', 'min:1', "max:{$max}", 'regex:/^[0-9\-]+$/'],
            'client_uuid' => ['nullable', 'uuid'],
        ];
    }

    public function messages(): array
    {
        return [
            'token_no.regex' => __('meters.errors.token_format'),
        ];
    }

    public function attributes(): array
    {
        return collect(['amount', 'units_added', 'recharged_on', 'payment_account_id', 'token_no'])
            ->mapWithKeys(fn (string $f) => [$f => __('meters.recharge.'.$f)])->all();
    }

    /** The data MeterReadings::recharge takes (paisa, thousandths). */
    public function serviceData(): array
    {
        $v = $this->validated();

        return [
            'amount_paisa' => Num::parse((string) $v['amount'], 2),
            'units_added' => isset($v['units_added']) && $v['units_added'] !== '' ? Num::parse((string) $v['units_added'], Num::QTY) : null,
            'recharged_on' => (string) $v['recharged_on'],
            'payment_account_id' => (string) $v['payment_account_id'],
            'token_no' => ($v['token_no'] ?? '') !== '' ? (string) $v['token_no'] : null,
            'client_uuid' => $v['client_uuid'] ?? null,
        ];
    }
}
