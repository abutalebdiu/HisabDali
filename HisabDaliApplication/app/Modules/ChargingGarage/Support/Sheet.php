<?php

namespace App\Modules\ChargingGarage\Support;

use App\Models\Business;
use App\Modules\ChargingGarage\Models\ChargingLog;
use App\Modules\ChargingGarage\Models\ChargingRate;
use App\Modules\ChargingGarage\Models\ChargingVehicle;
use App\Modules\Parties\Support\PartyBalances;
use App\Modules\Stock\Support\Num;
use Illuminate\Database\Eloquent\Collection;

/** M40.04 The list of one night: the vehicles that come every night, what is written of them, and what else came. Reads only. Added by hand (batch 26). */
final class Sheet
{
    /** @return array{open: list<array{vehicle: ChargingVehicle, way: string, price: ?int, night: int, last: ?float, owes: int}>, written: Collection<int, ChargingLog>, sums: array<string, int>} */
    public static function of(Business $business, string $night): array
    {
        $id = (string) $business->getKey();
        $written = ChargingLog::query()->withoutGlobalScope('business')->standing()->where('business_id', $id)->where('night_on', $night)->with(['party', 'vehicle', 'voucher'])->orderBy('vehicle_name')->orderBy('turn')->get();
        $vehicles = ChargingVehicle::query()->withoutGlobalScope('business')->active()->where('business_id', $id)->where('regular', true)->where('since_on', '<=', $night)->whereNotIn('id', $written->pluck('charging_vehicle_id')->filter())->with('party')->orderBy('name')->get();
        $book = Rates::book($business, $night);
        $owes = PartyBalances::receivables($id, $vehicles->pluck('party_id')->filter()->unique()->values()->all());
        $last = self::lastReadings($vehicles->pluck('id')->all());

        return [
            'open' => $vehicles->map(fn (ChargingVehicle $v) => [
                'vehicle' => $v, 'way' => $v->way(), 'price' => in_array($v->way(), [ChargingRate::CHARGE, ChargingRate::UNIT], true) ? Rates::pick($book, $v->way(), $v->kind, (string) $v->getKey()) : null,
                'night' => in_array($v->way(), [ChargingRate::CHARGE, ChargingRate::UNIT], true) ? (int) Rates::pick($book, ChargingRate::NIGHT, $v->kind, (string) $v->getKey()) : 0, 'last' => $last[(string) $v->getKey()] ?? null, 'owes' => $owes[(string) $v->party_id] ?? 0,
            ])->values()->all(),
            'written' => $written,
            'sums' => self::sums($written),
        ];
    }

    /** @param Collection<int, ChargingLog> $logs @return array{charged: int, absent: int, units: int, amount: int, paid: int, due: int} units in thousandths */
    public static function sums(Collection $logs): array
    {
        return [
            'charged' => $logs->where('state', ChargingLog::CHARGED)->count(), 'absent' => $logs->where('state', ChargingLog::ABSENT)->count(), 'units' => (int) $logs->sum(fn (ChargingLog $l) => Num::parse((string) ($l->getRawOriginal('units') ?? '0'), Num::QTY)),
            'amount' => (int) $logs->sum('amount_paisa'), 'paid' => (int) $logs->sum(fn (ChargingLog $l) => $l->paidPaisa()), 'due' => (int) $logs->sum(fn (ChargingLog $l) => $l->duePaisa()),
        ];
    }

    /** What the sub-meter said the last time, by vehicle. @param list<string> $vehicleIds @return array<string, float> */
    public static function lastReadings(array $vehicleIds): array
    {
        return $vehicleIds === [] ? [] : ChargingLog::query()->withoutGlobalScope('business')->standing()->whereIn('charging_vehicle_id', $vehicleIds)->whereNotNull('meter_after')->toBase()
            ->selectRaw('distinct on (charging_vehicle_id) charging_vehicle_id, meter_after')->orderBy('charging_vehicle_id')->orderByDesc('night_on')->orderByDesc('turn')->pluck('meter_after', 'charging_vehicle_id')->map(fn ($v) => (float) $v)->all();
    }
}
