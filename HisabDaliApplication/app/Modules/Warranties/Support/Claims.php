<?php

namespace App\Modules\Warranties\Support;

use App\Models\Business;
use App\Modules\PhoneGoods\Models\PhoneGood;
use App\Modules\PhoneGoods\Support\ShopSettings;
use App\Modules\Serials\Models\SerialUnit;
use App\Modules\Serials\Support\SerialBook;
use App\Modules\Serials\Support\Serials;
use App\Modules\TailorMeasures\Support\Customers;
use App\Modules\Warranties\Models\ServiceCenter;
use App\Modules\Warranties\Models\Warranty;
use App\Modules\Warranties\Models\WarrantyClaim;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M63.02 The only writer of warranty_claims: a customer brings a thing, it
 * goes to the service centre, comes back repaired, replaced or refused, and is
 * handed over. The thing is the customer's: nothing here touches the stock or
 * the books. A new number of a replaced phone is written on its piece
 * (SerialBook::renumber); a new one out of the shop's own stock is an ordinary
 * return and sale. One claim is locked for each step. Added by hand (batch 38).
 */
final class Claims
{
    /**
     * @param  array<string, mixed>  $data  form_key, warranty_id or (thing, brand, number), party_id or (name, mobile, same_person), fault, has_slip, came_on
     *
     * @throws WarrantyException and TailorException (the customer)
     */
    public static function open(Business $b, array $data, string $userId): WarrantyClaim
    {
        return DB::transaction(function () use ($b, $data, $userId) {
            // Running numbers, and the same form sent twice.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['warranty.claim:'.$b->getKey()]);
            $key = Str::isUuid($data['form_key'] ?? '') ? (string) $data['form_key'] : null;

            if ($key !== null && ($found = self::query($b)->where('form_key', $key)->first()) !== null) {
                return $found;
            }

            $warranty = filled($data['warranty_id'] ?? null) ? (Warranty::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->with(['item', 'unit', 'sale'])->find($data['warranty_id']) ?? throw new WarrantyException('gone')) : null;
            $unit = $warranty?->unit ?? (($n = Serials::clean($data['number'] ?? null)) === null ? null : self::sold($b, $n));
            $item = $warranty?->item ?? $unit?->item;
            $thing = $item?->name ?? trim((string) ($data['thing'] ?? ''));
            $thing === '' && throw new WarrantyException('thing', [], 'thing');

            if ($unit !== null && ($open = self::query($b)->where('serial_unit_id', $unit->getKey())->where('state', '!=', WarrantyClaim::DONE)->first()) !== null) {
                throw new WarrantyException('open_already', ['n' => \App\Support\Display::number($open->no)]);
            }

            $party = filled($data['party_id'] ?? null) || filled($data['name'] ?? null) || filled($data['mobile'] ?? null) ? (string) Customers::of($b, $data)->getKey() : ($warranty?->sale?->party_id ?? $unit?->sale?->party_id);
            $good = $item === null ? null : PhoneGood::query()->withoutGlobalScope('business')->where('item_id', $item->getKey())->first();
            $claim = new WarrantyClaim;
            $claim->forceFill([
                'business_id' => $b->getKey(), 'no' => (int) self::query($b)->max('no') + 1, 'form_key' => $key, 'warranty_id' => $warranty?->getKey(), 'serial_unit_id' => $unit?->getKey(), 'item_id' => $item?->getKey(), 'party_id' => $party,
                'thing' => mb_substr($thing, 0, 160), 'brand' => $good?->brand ?? (filled($data['brand'] ?? null) ? (string) $data['brand'] : null), 'number' => $unit?->number ?? Serials::clean($data['number'] ?? null), 'fault' => (string) $data['fault'], 'has_slip' => (bool) ($data['has_slip'] ?? false),
                'state' => WarrantyClaim::HERE, 'came_on' => (string) $data['came_on'], 'service_center_id' => $warranty?->service_center_id, 'created_by' => $userId,
            ])->save();
            self::audit($b, $claim, 'created');

            return $claim;
        });
    }

    /** @param array{service_center_id: string, day: string, job_no?: ?string} $data */
    public static function send(Business $b, WarrantyClaim $claim, array $data): void
    {
        self::step($b, $claim, [WarrantyClaim::HERE], function (WarrantyClaim $c) use ($b, $data) {
            $center = ServiceCenter::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->find($data['service_center_id']) ?? throw new WarrantyException('center', [], 'service_center_id');
            self::notBefore($data['day'], $c->came_on);
            $c->forceFill(['state' => WarrantyClaim::SENT, 'service_center_id' => $center->getKey(), 'sent_on' => $data['day'], 'job_no' => ($data['job_no'] ?? null) ?: null]);

            return 'sent';
        });
    }

    /** Back from the centre, or done in the shop. @param array{day: string, result: string, note?: ?string, new_number?: ?string, new_number2?: ?string, anyway?: bool} $data */
    public static function back(Business $b, WarrantyClaim $claim, array $data, string $userId): void
    {
        self::step($b, $claim, [WarrantyClaim::HERE, WarrantyClaim::SENT], function (WarrantyClaim $c) use ($b, $data, $userId) {
            self::notBefore($data['day'], $c->sent_on ?? $c->came_on);
            $new = $data['result'] === 'replaced' ? Serials::clean($data['new_number'] ?? null) : null;

            if ($data['result'] === 'replaced' && $c->unit !== null) {
                $new === null && throw new WarrantyException('new_number', [], 'new_number');
                $new === $c->unit->number && throw new WarrantyException('same_number', [], 'new_number');
                SerialBook::renumber($b, $c->unit, ['number' => $new, 'number2' => $data['new_number2'] ?? null, 'anyway' => ! empty($data['anyway'])], (string) __('warranty_claims.replaced_word', ['n' => $c->no], 'bn'), $userId);
            }
            if ($data['result'] === 'refused' && blank($data['note'] ?? null)) {
                throw new WarrantyException('why', [], 'note');
            }

            $c->forceFill(['state' => WarrantyClaim::BACK, 'back_on' => $data['day'], 'result' => $data['result'], 'result_note' => ($data['note'] ?? null) ?: null, 'new_number' => $new]);

            return 'back';
        });
    }

    public static function hand(Business $b, WarrantyClaim $claim, string $day): void
    {
        self::step($b, $claim, [WarrantyClaim::BACK], function (WarrantyClaim $c) use ($day) {
            self::notBefore($day, $c->back_on);
            $c->forceFill(['state' => WarrantyClaim::DONE, 'handed_on' => $day]);

            return 'handed';
        });
    }

    /** One step back: pressed by mistake. A new number that was written stays; it is put right on the page of the piece. */
    public static function undo(Business $b, WarrantyClaim $claim): void
    {
        self::step($b, $claim, [WarrantyClaim::SENT, WarrantyClaim::BACK, WarrantyClaim::DONE], function (WarrantyClaim $c) use ($b) {
            if ($c->state === WarrantyClaim::DONE && $c->serial_unit_id !== null && self::query($b)->where('serial_unit_id', $c->serial_unit_id)->where('state', '!=', WarrantyClaim::DONE)->exists()) {
                throw new WarrantyException('open_already', ['n' => '']);
            }
            if ($c->state === WarrantyClaim::BACK && $c->new_number !== null) {
                throw new WarrantyException('number_stays');
            }

            $c->forceFill(match ($c->state) {
                WarrantyClaim::DONE => ['state' => WarrantyClaim::BACK, 'handed_on' => null],
                WarrantyClaim::BACK => ['state' => $c->sent_on === null ? WarrantyClaim::HERE : WarrantyClaim::SENT, 'back_on' => null, 'result' => null, 'result_note' => null],
                default => ['state' => WarrantyClaim::HERE, 'sent_on' => null, 'job_no' => null],
            });

            return 'undone';
        });
    }

    /** The owner deletes the account: words about things of customers, and whose they were, go in the closed shops; days and results stay. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        DB::table('warranty_claims')->whereIn('business_id', clone $closed)->update(['party_id' => null, 'thing' => '', 'number' => null, 'new_number' => null, 'fault' => '', 'job_no' => null, 'result_note' => null]);
        DB::table('warranties')->whereIn('business_id', clone $closed)->update(['note' => null]);
        DB::table('serial_units')->whereIn('business_id', clone $closed)->update(['note' => null]);
        DB::table('serial_moves')->whereIn('business_id', $closed)->update(['note' => null]);
    }

    /** @return Builder<WarrantyClaim> */
    public static function query(Business $b): Builder
    {
        return WarrantyClaim::query()->withoutGlobalScope('business')->where('warranty_claims.business_id', $b->getKey());
    }

    /** At a centre longer than the shop waits. @return Builder<WarrantyClaim> */
    public static function late(Business $b, ?string $today = null): Builder
    {
        return self::query($b)->where('state', WarrantyClaim::SENT)->where('sent_on', '<=', CarbonImmutable::parse($today ?? Warranties::today())->subDays(ShopSettings::of($b)['center_days'])->toDateString());
    }

    /** Days a claim has been at the centre, or was there. */
    public static function daysAway(WarrantyClaim $c): ?int
    {
        return $c->sent_on === null ? null : (int) CarbonImmutable::parse($c->sent_on->toDateString())->diffInDays(CarbonImmutable::parse($c->back_on?->toDateString() ?? Warranties::today()));
    }

    // ------------------------------------------------------------------ steps

    /** @param list<string> $from */
    private static function step(Business $b, WarrantyClaim $claim, array $from, \Closure $do): void
    {
        DB::transaction(function () use ($b, $claim, $from, $do) {
            $row = self::query($b)->lockForUpdate()->with('unit.item')->findOrFail($claim->getKey());
            in_array($row->state, $from, true) || throw new WarrantyException('moved_on');
            $what = $do($row);
            $row->save();
            self::audit($b, $row, $what);
        });
    }

    private static function notBefore(string $day, mixed $least): void
    {
        $day < $least->toDateString() && throw new WarrantyException('too_early', ['day' => \App\Support\Display::date($least)], 'day');
    }

    /** The piece with this number, when this shop sold it. */
    private static function sold(Business $b, string $number): ?SerialUnit
    {
        $unit = Serials::find($b, $number);

        return $unit?->state === SerialUnit::SOLD ? $unit->load(['item', 'sale']) : null;
    }

    /** No fault and no name in the log. */
    private static function audit(Business $b, WarrantyClaim $claim, string $what): void
    {
        Audit::record('commerce.phone_shop.warranty_claim.'.$what, $claim, summary: (string) __('warranty_claims.audit.'.$what, ['n' => $claim->no], 'bn'), meta: array_filter(['state' => $claim->state, 'result' => $claim->result]), business: $b);
    }
}
