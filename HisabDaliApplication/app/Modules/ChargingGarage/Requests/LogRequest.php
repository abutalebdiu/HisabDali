<?php

namespace App\Modules\ChargingGarage\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ChargingGarage\Models\ChargingLog;
use App\Modules\ChargingGarage\Models\ChargingVehicle;
use App\Modules\Ledger\Support\Money;
use App\Modules\Stock\Support\Num;
use App\Modules\Vouchers\Support\VoucherSettings;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** M40.04 One night of one vehicle with everything about it: another sum, part of it paid, units, hours, or standing there only. Also a change of what is written ("why"). Added by hand (batch 26). */
class LogRequest extends FormRequest
{
    public const PAID = ['now', 'credit', 'part'];

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['night', 'before', 'after', 'units', 'amount', 'paid'];
    }

    protected function textFields(): array
    {
        return ['name', 'reason', 'note', 'why'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['again' => $this->boolean('again'), 'time_in' => BanglaInput::digits($this->input('time_in')), 'time_out' => BanglaInput::digits($this->input('time_out'))]);
    }

    private function changing(): bool
    {
        return $this->route('log') !== null;
    }

    public function rules(): array
    {
        [$min, $max] = VoucherSettings::range('reason');
        $units = ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:999999999'];

        return [
            'form_key' => ['required', 'uuid'], 'night' => $this->changing() ? ['nullable'] : ['required', ...FieldRules::businessDate()], 'vehicle_id' => ['nullable', 'uuid'],
            'name' => ['nullable', ...($this->changing() ? [] : ['required_without:vehicle_id']), ...FieldRules::shortText(80)], 'kind' => ['nullable', ...FieldRules::oneOf(ChargingVehicle::KINDS)],
            'state' => ['required', ...FieldRules::oneOf(ChargingLog::STATES)], 'before' => $units, 'after' => $units, 'units' => $units,
            'amount' => ['nullable', ...FieldRules::moneyOrZero()], 'reason' => ['nullable', ...FieldRules::shortText(200)],
            'paid_by' => ['nullable', ...FieldRules::oneOf(self::PAID)], 'paid' => ['nullable', 'required_if:paid_by,part', ...FieldRules::money()], 'account_id' => ['nullable', 'uuid'],
            'time_in' => ['nullable', 'date_format:H:i'], 'time_out' => ['nullable', 'date_format:H:i'], 'note' => ['nullable', ...FieldRules::shortText(200)], 'again' => ['boolean'],
            'why' => $this->changing() ? ['required', 'string', 'min:'.$min, 'max:'.min($max, 200)] : ['nullable'],
        ];
    }

    /** @return array<string, mixed> as Logs::write */
    public function values(): array
    {
        $v = $this->validated();
        $milli = fn (string $f): ?int => blank($v[$f] ?? null) ? null : Num::parse((string) $v[$f], Num::QTY);
        $paisa = fn (string $f): ?int => blank($v[$f] ?? null) ? null : Money::toPaisa((string) $v[$f]);
        $by = ($v['paid_by'] ?? null) ?: 'now';

        return ['form_key' => $v['form_key'], 'state' => $v['state'], 'before' => $milli('before'), 'after' => $milli('after'), 'units' => $milli('units'), 'amount' => $paisa('amount'), 'reason' => $v['reason'] ?? null,
            'paid_by' => $by === 'credit' ? 'credit' : 'now', 'paid' => $by === 'part' ? $paisa('paid') : null, 'account_id' => $v['account_id'] ?? null, 'time_in' => ($v['time_in'] ?? null) ?: null, 'time_out' => ($v['time_out'] ?? null) ?: null,
            'note' => ($v['note'] ?? null) ?: null, 'again' => (bool) $v['again']] + ($this->changing() ? [] : ['name' => $v['name'] ?? null, 'kind' => ($v['kind'] ?? null) ?: 'other']);
    }

    public function attributes(): array
    {
        return (array) __('charging.fields');
    }
}
