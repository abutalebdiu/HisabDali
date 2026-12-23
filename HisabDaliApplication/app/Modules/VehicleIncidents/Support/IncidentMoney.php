<?php

namespace App\Modules\VehicleIncidents\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\VehicleIncidents\Models\VehicleIncident;
use App\Modules\VehicleIncidents\Models\VehicleIncidentMoney;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M37.06 The money of an incident, each sum a voucher of its own with the
 * vehicle on it:
 *
 *     cost      paid now or due: Dr 5955 / Cr money or 2010
 *     share     what the driver bears: Dr 1100 (driver) / Cr 5960
 *     recovery  from an insurer or the other side: Dr money / Cr 5960
 *
 * What others bear is never more than the cost, so a cost is taken back only
 * after the parts that rest on it (IncidentKeeper asks the same for the
 * general page of vouchers). A share is let off by taking it back here: the
 * cost is the owner's again. What a driver is let off on the pages of the
 * daily deposit is something else, a discount on all he owes.
 *
 * The only writer of vehicle_incident_money. Added by hand (batch 24).
 */
final class IncidentMoney
{
    /**
     * @param  array{amount: int, day: string, what: string, pay: string, account_id?: ?string, party_id?: ?string, note?: ?string, key: string}  $data  pay: now (account_id) or due (party_id); in paisa
     * @param  bool  $over  the incident is settled with it
     *
     * @throws IncidentException|VoucherException|PostingException
     */
    public static function cost(VehicleIncident $incident, array $data, ?string $userId, bool $over = false): VehicleIncidentMoney
    {
        return self::write($incident, VehicleIncidentMoney::COST, $data, 'cost_', $userId, function (Business $business, VehicleIncident $row) use ($data, $over, $userId) {
            $due = $data['pay'] === 'due';

            if ($due && blank($data['party_id'] ?? null)) {
                throw new IncidentException('due_party', [], 'cost_party');
            }

            $lines = [['line_kind' => 'account', 'account_id' => (string) SystemAccounts::ensure($business, (string) IncidentSettings::get('cost_account'))->getKey(), 'amount_paisa' => $data['amount'], 'description' => __('vehicle_incidents.costs.'.$data['what'], [], 'bn')]];
            $due || $lines[] = ['line_kind' => 'payment', 'account_id' => (string) ($data['account_id'] ?? ''), 'amount_paisa' => $data['amount']];

            return [$data['party_id'] ?? null, $lines, fn () => $over ? Incidents::settle($row, $userId) : null];
        });
    }

    /**
     * The driver bears a part. He owes it with his daily deposits.
     *
     * @param  array{amount: int, day: string, note: string, key: string}  $data
     *
     * @throws IncidentException no_driver, share_reason, more_than_left; VoucherException|PostingException
     */
    public static function share(VehicleIncident $incident, array $data, ?string $userId): VehicleIncidentMoney
    {
        $money = self::write($incident, VehicleIncidentMoney::SHARE, $data, 'share_', $userId, function (Business $business, VehicleIncident $row) use ($data) {
            if ($row->driver === null) {
                throw new IncidentException('no_driver', [], 'share_amount');
            }

            if (mb_strlen(trim((string) ($data['note'] ?? ''))) < (int) IncidentSettings::get('reason_min')) {
                throw new IncidentException('share_reason', [], 'share_note');
            }

            self::notMore($row, $data['amount'], 'share_amount');

            return [(string) $row->driver->party_id, [['line_kind' => 'account', 'account_id' => (string) SystemAccounts::ensure($business, (string) IncidentSettings::get('back_account'))->getKey(), 'amount_paisa' => $data['amount']]], null];
        });

        return $money;
    }

    /**
     * Money came from an insurer or the other side.
     *
     * @param  array{amount: int, day: string, what: string, account_id: string, party_id?: ?string, note?: ?string, key: string}  $data
     *
     * @throws IncidentException more_than_left; VoucherException|PostingException
     */
    public static function recover(VehicleIncident $incident, array $data, ?string $userId): VehicleIncidentMoney
    {
        return self::write($incident, VehicleIncidentMoney::RECOVERY, $data, 'back_', $userId, function (Business $business, VehicleIncident $row) use ($data) {
            self::notMore($row, $data['amount'], 'back_amount');

            return [$data['party_id'] ?? null, [['line_kind' => 'payment', 'account_id' => $data['account_id'], 'amount_paisa' => $data['amount']]], null];
        });
    }

    /** Taken back with the reason, also on a settled incident. @throws IncidentException reversed; VoucherException|PostingException */
    public static function reverse(VehicleIncidentMoney $money, string $reason, ?string $userId): void
    {
        DB::transaction(function () use ($money, $reason, $userId) {
            Incidents::lock((string) $money->vehicle_incident_id);
            $voucher = Voucher::query()->withoutGlobalScope('business')->where('business_id', $money->business_id)->findOrFail($money->voucher_id);

            if (! $voucher->isPosted()) {
                throw new IncidentException('reversed', [], 'reason');
            }

            Vouchers::reverse($voucher, $reason, $userId);
        });
    }

    /**
     * What stands, in paisa: the cost, who bears what of it, and the owner's own rest.
     *
     * @param  list<string>  $incidentIds
     * @return array<string, array{cost: int, share: int, back: int, own: int}> every id has values
     */
    public static function sums(array $incidentIds): array
    {
        $out = array_fill_keys($incidentIds, ['cost' => 0, 'share' => 0, 'back' => 0, 'own' => 0]);

        if ($incidentIds === []) {
            return $out;
        }

        $rows = VehicleIncidentMoney::query()->withoutGlobalScope('business')->whereIn('vehicle_incident_id', $incidentIds)->live()->toBase()
            ->groupBy('vehicle_incident_id', 'kind')->selectRaw('vehicle_incident_id, kind, SUM(amount_paisa) AS paisa')->get();

        foreach ($rows as $row) {
            $out[(string) $row->vehicle_incident_id][$row->kind === VehicleIncidentMoney::RECOVERY ? 'back' : $row->kind] = (int) $row->paisa;
        }

        return array_map(fn (array $s) => ['own' => $s['cost'] - $s['share'] - $s['back']] + $s, $out);
    }

    /** @return array{cost: int, share: int, back: int, own: int} */
    public static function of(VehicleIncident $incident): array
    {
        return self::sums([(string) $incident->getKey()])[(string) $incident->getKey()];
    }

    // ------------------------------------------------------------------ steps

    /** @throws IncidentException no_cost, more_than_left */
    private static function notMore(VehicleIncident $row, int $amount, string $field): void
    {
        $sums = self::of($row);

        if ($sums['cost'] === 0) {
            throw new IncidentException('no_cost', [], $field);
        }

        if ($amount > $sums['own']) {
            throw new IncidentException($sums['own'] > 0 ? 'more_than_left' : 'nothing_left', ['amount' => Money::show($sums['own'])], $field);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  string  $box  what the names of the boxes of this form begin with
     * @param  \Closure(Business, VehicleIncident): array{0: ?string, 1: list<array<string, mixed>>, 2: ?\Closure}  $make  the party, the lines, and what is done afterwards
     */
    private static function write(VehicleIncident $incident, string $kind, array $data, string $box, ?string $userId, \Closure $make): VehicleIncidentMoney
    {
        if (! Str::isUuid((string) $data['key'])) {
            throw new IncidentException('form', [], $box.'amount');
        }

        if ($data['amount'] <= 0) {
            throw new IncidentException('amount', [], $box.'amount');
        }

        return DB::transaction(function () use ($incident, $kind, $data, $box, $userId, $make) {
            $row = Incidents::lock($incident);
            $before = VehicleIncidentMoney::query()->withoutGlobalScope('business')->where('business_id', $row->business_id)->where('form_key', strtolower($data['key']))->first();

            if ($before !== null) {
                return $before;
            }

            Incidents::mustBeOpen($row);

            if ($data['day'] < $row->day->toDateString()) {
                throw new IncidentException('before_day', ['day' => Display::date($row->day)], $box.'day');
            }

            $business = Business::query()->findOrFail($row->business_id);
            [$party, $lines, $then] = $make($business, $row);
            $note = trim((string) ($data['note'] ?? ''));
            $what = $kind === VehicleIncidentMoney::COST ? ': '.__('vehicle_incidents.costs.'.$data['what'], [], 'bn') : '';

            $voucher = Vouchers::create($business, 'incident_'.$kind, [
                'voucher_date' => $data['day'], 'party_id' => $party ?: null, 'asset_id' => (string) $row->asset_id,
                'notes' => mb_substr(Incidents::label($row, 'bn').$what.($note === '' ? '' : ': '.$note), 0, 250),
                'meta' => ['vehicle_incident_id' => (string) $row->getKey()],
            ], $lines, $userId);

            $money = new VehicleIncidentMoney;
            $money->forceFill([
                'business_id' => $row->business_id, 'vehicle_incident_id' => $row->getKey(), 'kind' => $kind, 'what' => $kind === VehicleIncidentMoney::SHARE ? null : $data['what'], 'day' => $data['day'], 'party_id' => $party ?: null,
                'amount_paisa' => $data['amount'], 'note' => $note === '' ? null : mb_substr($note, 0, 200), 'voucher_id' => $voucher->getKey(), 'form_key' => strtolower($data['key']), 'created_by' => $userId,
            ])->save();
            $then === null || $then();
            $kind === VehicleIncidentMoney::SHARE && DB::afterCommit(fn () => DriverNews::share($money, true));

            return $money->setRelation('voucher', $voucher)->setRelation('incident', $row);
        });
    }
}
