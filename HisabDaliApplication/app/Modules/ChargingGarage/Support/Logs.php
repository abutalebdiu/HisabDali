<?php

namespace App\Modules\ChargingGarage\Support;

use App\Models\Business;
use App\Modules\ChargingGarage\Models\ChargingLog;
use App\Modules\ChargingGarage\Models\ChargingRate;
use App\Modules\ChargingGarage\Models\ChargingVehicle;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Stock\Support\Num;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M40.04 The charge book: what was done for a vehicle in a night, and the
 * voucher of it.
 *
 *  - charge: the price of a charge, unit: units × the price of one; the price
 *    of standing there for a night is added where there is one;
 *  - month: written down without a sum, the bill is made once a month
 *    (MonthBills); own: a vehicle of the business, for the units only;
 *  - another sum than the prices make needs a reason; without a price the
 *    sum is typed.
 *
 * A row is never changed: change() takes it back and writes a new one. Lock
 * order: the vehicle (or the business for one that comes once), the row, the
 * voucher. The only writer of charging_logs but for ChargingKeeper. Added by
 * hand (batch 26).
 */
final class Logs
{
    /**
     * $data: state, form_key, before, after, units (thousandths or null),
     * amount, paid (paisa or null), paid_by (now, credit), account_id, reason,
     * time_in, time_out, note, again (it came a second time that night), sheet
     * (pressed on the list, where the same twice is no fault); for a
     * vehicle that comes once also name and kind.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ChargingException|VoucherException|PostingException
     */
    public static function write(Business $business, ?ChargingVehicle $vehicle, string $night, array $data, ?string $userId): ChargingLog
    {
        return DB::transaction(function () use ($business, $vehicle, $night, $data, $userId) {
            $key = Str::isUuid((string) ($data['form_key'] ?? '')) ? strtolower((string) $data['form_key']) : throw new ChargingException('form');
            $vehicle = $vehicle === null ? null : GarageVehicles::lock($vehicle);
            $vehicle === null && Business::query()->whereKey($business->getKey())->lockForUpdate()->first();
            $had = ChargingLog::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', $key)->first();

            if ($had !== null) {
                return $had;
            }

            ChargingSettings::mustBeOpen($business, $night);
            $state = (string) $data['state'];
            [$turn, $same] = self::turn($vehicle, $night, $data);

            if ($same !== null) {
                return $same;
            }

            $sum = self::sum($business, $vehicle, $night, $data);
            $log = new ChargingLog;
            $log->forceFill([
                'business_id' => $business->getKey(), 'charging_vehicle_id' => $vehicle?->getKey(), 'party_id' => $vehicle?->party_id, 'vehicle_name' => $sum['name'], 'kind' => $sum['kind'],
                'night_on' => $night, 'turn' => $turn, 'state' => $state, 'bill_by' => $sum['way'], 'time_in' => $data['time_in'] ?? null, 'time_out' => $data['time_out'] ?? null,
                'meter_before' => self::milli($sum['before']), 'meter_after' => self::milli($sum['after']), 'units' => self::milli($sum['units']), 'rate_paisa' => $sum['rate'], 'charge_paisa' => $sum['charge'], 'parking_paisa' => $sum['parking'],
                'amount_paisa' => $sum['amount'], 'reason' => $sum['reason'], 'note' => $data['note'] ?? null, 'form_key' => $key, 'created_by' => $userId,
            ])->save();
            $log->setRelation('vehicle', $vehicle)->setRelation('party', $vehicle?->party);

            if ($sum['amount'] > 0) {
                $paid = ($data['paid_by'] ?? 'now') === 'credit' ? 0 : ($data['paid'] ?? $sum['amount']);
                $voucher = Bill::write($business, $vehicle?->party_id, $night, self::lines($log), (int) $paid, $data['account_id'] ?? null, $log->label(), ['charging_log_id' => (string) $log->getKey()], $userId);
                $log->forceFill(['voucher_id' => $voucher->getKey()])->save();
                $log->setRelation('voucher', $voucher);
            }

            // The voucher has its own line in the log; what carries no money, or another sum than the price, is said here.
            if ($sum['changed']) {
                Audit::record('transport.charging.log.other_sum', $log, summary: __('charging.audit.other_sum', ['name' => $log->label(), 'day' => Display::date($log->night_on)], 'bn'), meta: ['price' => Money::toTaka((int) $log->listPaisa()), 'asked' => Money::toTaka($log->amount_paisa), 'reason' => $log->reason], business: $business);
            } elseif ($log->voucher_id === null) {
                Audit::record('transport.charging.log.created', $log, summary: __('charging.audit.log', ['name' => $log->label(), 'day' => Display::date($log->night_on), 'state' => __('charging.states.'.$state, [], 'bn')], 'bn'), business: $business);
            }

            return $log;
        });
    }

    /** It was written wrongly: the row and its voucher go back together. @throws ChargingException|VoucherException|PostingException */
    public static function undo(ChargingLog $log, string $reason, ?string $userId): void
    {
        DB::transaction(function () use ($log, $reason, $userId) {
            $log->vehicle === null || GarageVehicles::lock($log->vehicle);
            $row = ChargingLog::query()->withoutGlobalScope('business')->whereKey($log->getKey())->lockForUpdate()->with('voucher')->firstOrFail();

            if ($row->isUndone()) {
                throw new ChargingException('undone', [], 'reason');
            }

            ChargingSettings::mustBeOpen(Business::query()->findOrFail($row->business_id), $row->night_on->toDateString());

            if ($row->voucher?->isPosted()) {
                // ChargingKeeper marks the row.
                Vouchers::reverse($row->voucher, $reason, $userId);
            } else {
                $row->forceFill(['undone_at' => now(), 'undone_by' => $userId, 'undo_reason' => mb_substr($reason, 0, 250)])->save();
                Audit::record('transport.charging.log.undone', $row, summary: __('charging.audit.log_undone', ['name' => $row->label(), 'day' => Display::date($row->night_on)], 'bn'), meta: ['reason' => $reason], business: (string) $row->business_id);
            }
        });
        $log->refresh();
    }

    /**
     * Another state, sum or units for the same night.
     *
     * @param  array<string, mixed>  $data  as write()
     *
     * @throws ChargingException|VoucherException|PostingException
     */
    public static function change(ChargingLog $log, array $data, string $why, ?string $userId): ChargingLog
    {
        return DB::transaction(function () use ($log, $data, $why, $userId) {
            $business = Business::query()->findOrFail($log->business_id);
            $had = ChargingLog::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', strtolower((string) ($data['form_key'] ?? '')))->first();

            if ($had !== null) {
                return $had;
            }

            self::undo($log, $why, $userId);
            $new = self::write($business, $log->vehicle, $log->night_on->toDateString(), $data + ['name' => $log->vehicle_name, 'kind' => $log->kind, 'again' => self::others($log)], $userId);
            Audit::record('transport.charging.log.changed', $new, summary: __('charging.audit.log_changed', ['name' => $new->label(), 'day' => Display::date($new->night_on)], 'bn'), meta: ['before_id' => (string) $log->getKey(), 'reason' => $why], business: $business);

            return $new;
        });
    }

    /**
     * What a night comes to, before it is written.
     *
     * @param  array<string, mixed>  $data
     * @return array{name: string, kind: string, way: string, before: ?int, after: ?int, units: ?int, rate: ?int, charge: ?int, parking: int, amount: int, reason: ?string, changed: bool}
     */
    private static function sum(Business $business, ?ChargingVehicle $vehicle, string $night, array $data): array
    {
        $state = (string) $data['state'];
        $name = $vehicle?->name ?? trim((string) ($data['name'] ?? ''));
        $name === '' && throw new ChargingException('vehicle_name', [], 'name');
        $kind = (string) ($vehicle?->kind ?? $data['kind'] ?? 'other');
        [$before, $after, $units] = $state === ChargingLog::CHARGED ? self::units($data) : [null, null, null];
        // One that comes once is billed by its units when they were read, else by the charge.
        $way = $vehicle?->way() ?? ($units === null ? ChargingRate::CHARGE : ChargingRate::UNIT);
        $out = ['name' => mb_substr($name, 0, 80), 'kind' => $kind, 'way' => $way, 'before' => $before, 'after' => $after, 'units' => $units, 'rate' => null, 'charge' => 0, 'parking' => 0, 'amount' => 0, 'reason' => null, 'changed' => false];

        if ($state === ChargingLog::ABSENT || in_array($way, [ChargingLog::OWN, ChargingLog::MONTH], true)) {
            return $out;
        }

        $book = Rates::book($business, $night);
        $price = fn (string $what) => Rates::pick($book, $what, $kind, $vehicle === null ? null : (string) $vehicle->getKey());
        $typed = $data['amount'] ?? null;
        $out['parking'] = (int) $price(ChargingRate::NIGHT);

        if ($state === ChargingLog::CHARGED) {
            if ($way === ChargingRate::UNIT && $units === null && $typed === null) {
                throw new ChargingException('units', [], 'units');
            }

            $out['rate'] = $price($way);
            $out['charge'] = match (true) {
                $out['rate'] === null => null,
                $way === ChargingRate::CHARGE => $out['rate'],
                $units === null => null,
                default => Num::mulDiv($units, $out['rate'], 1000),
            };
        } elseif ($out['parking'] === 0) {
            $out['charge'] = null;
        }

        $list = $out['charge'] === null ? null : $out['charge'] + $out['parking'];

        if ($typed === null && $list === null) {
            throw new ChargingException($state === ChargingLog::PARKED ? 'no_night_price' : 'no_price', [], 'amount');
        }

        $out['amount'] = (int) ($typed ?? $list);
        $reason = trim((string) ($data['reason'] ?? ''));
        $out['changed'] = $list !== null && $out['amount'] !== $list;

        if (($out['changed'] || $out['amount'] === 0) && mb_strlen($reason) < (int) ChargingSettings::get('reason_min')) {
            throw new ChargingException($out['amount'] === 0 ? 'free_reason' : 'reason', ['amount' => Money::show((int) $list)], 'reason');
        }

        $out['reason'] = $reason === '' ? null : mb_substr($reason, 0, 200);

        return $out;
    }

    /** Thousandths of the sub-meter before and after, and the units. @param array<string, mixed> $data @return array{0: ?int, 1: ?int, 2: ?int} */
    private static function units(array $data): array
    {
        [$before, $after, $units] = [$data['before'] ?? null, $data['after'] ?? null, $data['units'] ?? null];

        if ($after === null) {
            // The one before may stand there from the last time; without the one after it says nothing.
            $before = null;
        } elseif ($before === null) {
            throw new ChargingException('both_readings', [], 'before');
        }

        if ($before !== null) {
            $after <= $before && throw new ChargingException('reading_less', ['before' => Display::quantity(Num::format($before, Num::QTY))], 'after');
            $units = $after - $before;
        }
        if ($units !== null && ($units <= 0 || $units > (int) ChargingSettings::get('units_max') * 1000)) {
            throw new ChargingException('units_many', ['max' => Display::number((int) ChargingSettings::get('units_max'))], $before === null ? 'units' : 'after');
        }

        return [$before, $after, $units];
    }

    /** Which turn of the night it is, or the row that says the same already. @param array<string, mixed> $data @return array{0: int, 1: ?ChargingLog} */
    private static function turn(?ChargingVehicle $vehicle, string $night, array $data): array
    {
        $state = (string) $data['state'];

        if ($vehicle === null) {
            return [1, null];
        }
        if (! $vehicle->isActive()) {
            throw new ChargingException('left', ['name' => $vehicle->name], 'state');
        }

        $rows = ChargingLog::query()->withoutGlobalScope('business')->standing()->where('charging_vehicle_id', $vehicle->getKey())->where('night_on', $night)->with('voucher')->orderBy('turn')->get();

        if ($rows->isEmpty()) {
            return [1, null];
        }
        // Two people press the same on the sheet: the second finds it done.
        if (($data['sheet'] ?? false) && ($same = $rows->firstWhere('state', $state)) !== null && ($same->amount_paisa === 0 || ($same->duePaisa() > 0) === (($data['paid_by'] ?? 'now') === 'credit'))) {
            return [1, $same];
        }
        if (($data['again'] ?? false) && $state !== ChargingLog::ABSENT && ! $rows->contains('state', ChargingLog::ABSENT)) {
            $free = collect(range(1, $rows->count() + 1))->first(fn (int $n) => ! $rows->contains('turn', $n));

            return [(int) $free, null];
        }

        throw new ChargingException('written', ['state' => __('charging.states.'.$rows->first()->state)], 'state');
    }

    private static function others(ChargingLog $log): bool
    {
        return $log->charging_vehicle_id !== null && ChargingLog::query()->withoutGlobalScope('business')->standing()->where('charging_vehicle_id', $log->charging_vehicle_id)->where('night_on', $log->night_on->toDateString())->exists();
    }

    /** The lines of the bill, in Bangla like all words of the books. @return list<array{0: string, 1: int}> */
    private static function lines(ChargingLog $log): array
    {
        $said = fn (string $what) => __('charging.lines.'.$what, ['vehicle' => $log->vehicle_name, 'day' => self::bangla($log->night_on), 'units' => $log->units === null ? '' : self::digits(rtrim(rtrim(number_format($log->units, 3, '.', ''), '0'), '.'))], 'bn');
        $main = $log->state === ChargingLog::PARKED ? 'night' : ($log->bill_by === ChargingRate::UNIT && $log->units !== null ? 'unit' : 'charge');

        if ($log->amount_paisa !== $log->listPaisa() || $log->state === ChargingLog::PARKED) {
            return [[$said($main), $log->amount_paisa]];
        }

        return array_values(array_filter([[$said($main), (int) $log->charge_paisa], [$said('night'), $log->parking_paisa]], fn (array $line) => $line[1] > 0));
    }

    private static function bangla(\DateTimeInterface $day): string
    {
        return self::digits(CarbonImmutable::instance($day)->format('d-m-Y'));
    }

    private static function digits(string $text): string
    {
        return strtr($text, array_combine(range('0', '9'), ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯']));
    }

    private static function milli(?int $value): ?string
    {
        return $value === null ? null : Num::format($value, Num::QTY);
    }
}
