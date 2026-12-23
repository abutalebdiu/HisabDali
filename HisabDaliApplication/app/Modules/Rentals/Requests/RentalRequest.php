<?php

namespace App\Modules\Rentals\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\Rentals\Models\Rental;
use App\Modules\Rentals\Support\RentalSettings;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Carbon\CarbonImmutable;

/** M39.01 A booking, new or changed before the vehicle went out. Added by hand (batch 24). */
class RentalRequest extends FormRequest
{
    public const TIMES = ['from_at', 'to_at'];

    private const MONEY = ['rate', 'extra_km', 'extra_hour', 'advance', 'deposit'];

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['units', 'km_included', ...self::MONEY];
    }

    protected function mobileFields(): array
    {
        return ['mobile'];
    }

    protected function textFields(): array
    {
        return ['name', 'pickup', 'destination', 'note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(collect(self::TIMES)->mapWithKeys(fn (string $f) => [$f => BanglaInput::digits($this->input($f))])->all() + ['with_driver' => $this->boolean('with_driver'), 'papers_seen' => $this->boolean('papers_seen'), 'same_person' => $this->boolean('same_person')]);
    }

    public function rules(): array
    {
        return [
            'asset_id' => ['required', 'uuid'], 'from_at' => ['required', 'date_format:Y-m-d\TH:i'], 'to_at' => ['required', 'date_format:Y-m-d\TH:i', 'after:from_at'],
            'unit' => ['required', ...FieldRules::oneOf(Rental::UNITS)], 'units' => ['nullable', 'numeric', 'decimal:0,2', 'min:0.01', 'max:99999'], 'rate' => ['required', ...FieldRules::money()],
            'km_included' => ['nullable', ...FieldRules::count(0, (int) RentalSettings::get('km_max'))], 'extra_km' => ['nullable', ...FieldRules::moneyOrZero()], 'extra_hour' => ['nullable', ...FieldRules::moneyOrZero()],
            'with_driver' => ['boolean'], 'driver_id' => ['nullable', 'uuid'], 'papers_seen' => ['boolean'], 'fuel_by' => ['required', ...FieldRules::oneOf(RentalSettings::FUEL_BY)],
            'advance' => ['nullable', ...FieldRules::moneyOrZero()], 'deposit' => ['nullable', ...FieldRules::moneyOrZero()],
            'party_id' => ['nullable', 'uuid'], 'name' => ['nullable', 'required_without:party_id', ...FieldRules::personName()], 'mobile' => ['nullable', 'required_without:party_id', ...FieldRules::mobile()], 'same_person' => ['boolean'],
            'pickup' => ['nullable', ...FieldRules::shortText(200)], 'destination' => ['nullable', ...FieldRules::shortText(200)], 'note' => ['nullable', ...FieldRules::longText(500)],
            'key' => ['nullable', 'uuid'],
        ];
    }

    /** @return array<string, mixed> as Bookings::make */
    public function values(): array
    {
        $v = $this->validated();
        $paisa = fn (string $f): ?int => blank($v[$f] ?? null) ? null : Money::toPaisa((string) $v[$f]);

        return [
            'asset_id' => $v['asset_id'], 'from_at' => self::moment($v['from_at']), 'to_at' => self::moment($v['to_at']), 'unit' => $v['unit'], 'units' => blank($v['units'] ?? null) ? null : (float) $v['units'], 'rate_paisa' => $paisa('rate'),
            'km_included' => blank($v['km_included'] ?? null) ? null : (int) $v['km_included'], 'extra_km_paisa' => $paisa('extra_km') ?: null, 'extra_hour_paisa' => $paisa('extra_hour') ?: null,
            'with_driver' => (bool) $v['with_driver'], 'driver_id' => $v['driver_id'] ?? null, 'papers_seen' => (bool) $v['papers_seen'], 'fuel_by' => $v['fuel_by'],
            'advance_asked_paisa' => $paisa('advance') ?? 0, 'deposit_asked_paisa' => $paisa('deposit') ?? 0,
            'party_id' => $v['party_id'] ?? null, 'name' => $v['name'] ?? null, 'mobile' => $v['mobile'] ?? null, 'same_person' => (bool) $v['same_person'],
            'pickup' => $v['pickup'] ?? null, 'destination' => $v['destination'] ?? null, 'note' => $v['note'] ?? null, 'key' => $v['key'] ?? null,
        ];
    }

    /** "2026-12-26T08:30" as it is on the clock in Dhaka. */
    public static function moment(string $typed): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d\TH:i', $typed, 'Asia/Dhaka')->startOfMinute()->utc();
    }

    public function attributes(): array
    {
        return (array) __('rentals.fields');
    }
}
