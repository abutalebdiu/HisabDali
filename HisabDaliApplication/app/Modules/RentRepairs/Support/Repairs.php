<?php

namespace App\Modules\RentRepairs\Support;

use App\Models\Business;
use App\Modules\Properties\Models\RentUnit;
use App\Modules\Properties\Support\Houses;
use App\Modules\Properties\Support\RentException;
use App\Modules\Properties\Support\RentSettings;
use App\Modules\Properties\Support\Units;
use App\Modules\RentRepairs\Models\RentRepair;
use App\Modules\Tenants\Models\RentTenancy;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M55.06 The only writer of rent_repairs: what has to be mended, who pays in
 * the end, and what waits for the next bill of a tenant (forTenant, billed,
 * freed, used by M55.03). What it cost is written by Support\Costs into the
 * books. The change log names the unit, never what is wrong or a sum. Added
 * by hand (batch 34).
 */
final class Repairs
{
    /** Repairs the tenant pays that are on no bill yet, or got a cost since they were billed, the oldest first. @return list<array{id: string, words: string, paisa: int}> */
    public static function forTenant(RentTenancy $tenancy): array
    {
        return self::forTenants((string) $tenancy->business_id, [(string) $tenancy->getKey()])[(string) $tenancy->getKey()] ?? [];
    }

    /** The same for many tenants at once. @param list<string> $tenancies @return array<string, list<array{id: string, words: string, paisa: int}>> by tenancy; who has none is left out */
    public static function forTenants(string $businessId, array $tenancies): array
    {
        return RentRepair::query()->withoutGlobalScope('business')->where('business_id', $businessId)->whereIn('tenancy_id', $tenancies)->where('payer', RentRepair::TENANT)
            ->where(fn (Builder $q) => $q->whereNull('rent_bill_id')->orWhereExists(fn ($q) => $q->from('rent_repair_costs')->whereColumn('rent_repair_costs.repair_id', 'rent_repairs.id')->whereNull('rent_repair_costs.rent_bill_id')))->with('costs')->orderBy('asked_on')->orderBy('created_at')->get()
            ->filter(fn (RentRepair $r) => $r->isReady())->groupBy('tenancy_id')->map(fn ($rows) => $rows->map(fn (RentRepair $r) => ['id' => (string) $r->getKey(), 'words' => ($r->isBilled() ? __('rent_repairs.further', [], 'bn').' ' : '').self::line($r), 'paisa' => $r->toBill()])->values()->all())->all();
    }

    /**
     * They stand on this bill now, with the costs there are; inside the transaction that makes the bill. One that is on another bill
     * comes along only with a cost it got since then (batch 51). One that was on this bill already keeps what it has, unless its sum covers the new costs too.
     *
     * @param  list<string>  $ids
     * @param  array<string, int>  $sums  id => paisa on the bill
     *
     * @throws RentException billed, when another bill took one of them first
     */
    public static function billed(array $ids, string $billId, array $sums = []): void
    {
        $ids = array_values(array_unique(array_filter($ids, fn ($id) => Str::isUuid($id))));

        if ($ids === []) {
            return;
        }

        $rows = RentRepair::query()->withoutGlobalScope('business')->whereIn('id', $ids)->where('payer', RentRepair::TENANT)->with('costs')->get();
        $rows->count() === count($ids) || throw self::no('billed');

        foreach ($rows as $row) {
            $mine = (int) $row->costs->where('pivot.rent_bill_id', $billId)->sum('total_paisa');
            $here = $row->rent_bill_id === $billId || $mine > 0;
            // A page from before that bill still asks for just what is on it: not a second time.
            $sum = $sums[(string) $row->getKey()] ?? 0;
            $here || ! $row->isBilled() || ($row->further() > 0 && ($sum === $row->further() || $sum !== $row->cost() - $row->openCost())) || throw self::no('billed');
            $row->isBilled() || $row->forceFill(['rent_bill_id' => $billId])->saveQuietly();

            if (! $here || $row->openCost() > 0 && ($sums[(string) $row->getKey()] ?? 0) >= $mine + $row->openCost()) {
                DB::table('rent_repair_costs')->where('repair_id', $row->getKey())->whereNull('rent_bill_id')->update(['rent_bill_id' => $billId]);
            }
        }
    }

    /** The bill was undone: its repairs are offered again. $but: those that stay on a bill that is written anew. @param list<string> $but */
    public static function freed(string $billId, array $but = []): void
    {
        RentRepair::query()->withoutGlobalScope('business')->where('rent_bill_id', $billId)->whereNotIn('id', $but)->update(['rent_bill_id' => null]);
        DB::table('rent_repair_costs')->where('rent_bill_id', $billId)->whereNotIn('repair_id', $but)->update(['rent_bill_id' => null]);
    }

    /** What stands on the bill of a tenant: "পানির লাইন: রান্নাঘরের কল". */
    public static function line(RentRepair $repair): string
    {
        return mb_substr($repair->kindLabel().': '.Str::squish((string) $repair->content()['words']), 0, 120);
    }

    /** With everything a list shows; to be done first, then the newest. */
    public static function query(Business $business): Builder
    {
        return RentRepair::query()->withoutGlobalScope('business')->where('rent_repairs.business_id', $business->getKey())->with(['house', 'unit.house', 'costs', 'tenancy.party'])
            ->orderByRaw("CASE state WHEN 'open' THEN 0 WHEN 'running' THEN 1 ELSE 2 END")->orderByDesc('asked_on')->orderByDesc('created_at');
    }

    public static function find(Business $business, ?string $id): ?RentRepair
    {
        return $id !== null && Str::isUuid($id) ? self::query($business)->find($id) : null;
    }

    /**
     * @param  array<string, mixed>  $data  place (house or unit), kind, words, asked_on, state, done_on, payer, tenancy_id, tenant_paisa, form_key
     *
     * @throws RentException place, days, tenant, tenant_place
     */
    public static function add(Business $business, array $data, string $userId): RentRepair
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            RentSettings::lock($business);
            $key = strtolower((string) ($data['form_key'] ?? '')) ?: null;
            $had = $key === null ? null : self::query($business)->where('form_key', $key)->first();

            if ($had !== null) {
                return $had;
            }

            $row = new RentRepair;
            $row->forceFill(['business_id' => $business->getKey(), 'created_by' => $userId, 'form_key' => $key]);
            self::fill($business, $row, $data);
            $row->save();
            self::log('created', $row);

            return $row;
        });
    }

    /** @param array<string, mixed> $data as for add() @throws RentException also billed: what stands on a bill is changed there first */
    public static function update(RentRepair $repair, array $data): RentRepair
    {
        return DB::transaction(function () use ($repair, $data) {
            [$business, $row] = self::fresh($repair);
            $before = [(string) $row->house_id, (string) $row->unit_id];
            $asked = [$row->payer, $row->tenancy_id, $row->content()['tenant_paisa']];
            self::fill($business, $row, $data);

            if ($row->isBilled() && $asked !== [$row->payer, $row->tenancy_id, $row->content()['tenant_paisa']]) {
                throw self::no('billed', 'payer');
            }
            // Its costs stand in the books on that house or unit.
            if ($before !== [(string) $row->house_id, (string) $row->unit_id] && $row->costs()->exists()) {
                throw self::no('has_costs', 'place');
            }
            if (! $row->isDirty()) {
                return $row;
            }

            $fields = array_values(array_diff(array_keys($row->getDirty()), ['data_enc']));
            $row->save();
            self::log('updated', $row, ['fields' => $fields]);

            return $row;
        });
    }

    /** One press on the page of the repair. @throws RentException days */
    public static function state(RentRepair $repair, string $state, ?string $day = null): RentRepair
    {
        return DB::transaction(function () use ($repair, $state, $day) {
            [, $row] = self::fresh($repair);
            $row->state = in_array($state, RentRepair::STATES, true) ? $state : $row->state;
            $row->done_on = $row->state === RentRepair::DONE ? ($day ?? $row->done_on?->toDateString() ?? RentSettings::today()) : null;
            self::days($row);

            if ($row->isDirty()) {
                $row->save();
                self::log('state', $row, ['state' => $row->state]);
            }

            return $row;
        });
    }

    /** Written by mistake: only while nothing was paid for it and no bill has it. @throws RentException has_costs, billed */
    public static function remove(RentRepair $repair): void
    {
        DB::transaction(function () use ($repair) {
            [, $row] = self::fresh($repair);
            $row->isBilled() && throw self::no('billed');
            $row->costs()->exists() && throw self::no('has_costs_remove');
            $paths = $row->photos()->pluck('path')->all();
            self::log('removed', $row);
            $row->delete();
            DB::afterCommit(fn () => RepairPhotos::drop($paths));
        });
    }

    /** M01.05: the owner's account is deleted and the business closed with it: words, sums and pictures go; the books stay. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        DB::table('rent_repairs')->whereIn('business_id', clone $closed)->update(['data_enc' => null]);
        $paths = DB::table('rent_repair_photos')->whereIn('business_id', clone $closed)->pluck('path')->all();
        DB::table('rent_repair_photos')->whereIn('business_id', clone $closed)->delete();
        $paths === [] || DB::afterCommit(fn () => RepairPhotos::drop($paths));
    }

    /** The row again under the lock of the landlord. @return array{0: Business, 1: RentRepair} */
    public static function fresh(RentRepair $repair): array
    {
        $business = Business::query()->findOrFail($repair->business_id);
        RentSettings::lock($business);

        return [$business, RentRepair::query()->withoutGlobalScope('business')->whereKey($repair->getKey())->lockForUpdate()->firstOrFail()];
    }

    /** A house or unit of this landlord. @return ?array{0: string, 1: ?string} house, unit */
    public static function place(Business $business, ?string $id): ?array
    {
        $unit = Units::find($business, $id);
        $house = $unit === null ? Houses::find($business, $id) : null;

        return match (true) {
            $unit !== null => [(string) $unit->house_id, (string) $unit->getKey()],
            $house !== null => [(string) $house->getKey(), null],
            default => null,
        };
    }

    // ------------------------------------------------------------------ steps

    /** @param array<string, mixed> $data */
    private static function fill(Business $business, RentRepair $row, array $data): void
    {
        $data = Houses::clean($data);
        [$house, $unit] = self::place($business, $data['place'] ?? null) ?? throw self::no('place', 'place');
        $row->forceFill(['house_id' => $house, 'unit_id' => $unit, 'kind' => $data['kind'], 'asked_on' => $data['asked_on'], 'state' => $data['state'] ?? RentRepair::OPEN, 'payer' => $data['payer'] ?? RentRepair::OWNER]);
        $row->done_on = $row->state === RentRepair::DONE ? ($data['done_on'] ?? $row->done_on?->toDateString() ?? max(RentSettings::today(), (string) $data['asked_on'])) : null;
        self::days($row);
        $tenant = $row->payer === RentRepair::TENANT;
        $row->tenancy_id = $tenant ? self::tenant($row, $data['tenancy_id'] ?? null) : null;
        $packed = Houses::pack(['words' => $data['words'], 'tenant_paisa' => $tenant ? ($data['tenant_paisa'] ?? null) : null]);
        // The same words in a new envelope are no change.
        $packed === $row->data || $row->data = $packed;
    }

    private static function days(RentRepair $row): void
    {
        $row->done_on !== null && $row->done_on->toDateString() < $row->asked_on->toDateString() && throw self::no('days', 'done_on');
    }

    /** Who is asked to pay: the one who was chosen, else the only one who lived in the unit on that day. */
    private static function tenant(RentRepair $row, ?string $id): string
    {
        $in = RentTenancy::query()->withoutGlobalScope('business')->where('business_id', $row->business_id)
            ->whereIn('unit_id', RentUnit::query()->withoutGlobalScope('business')->select('asset_id')->where('house_id', $row->house_id)->when($row->unit_id !== null, fn ($q) => $q->whereKey($row->unit_id)));

        if ($id !== null) {
            return Str::isUuid($id) && (clone $in)->whereKey($id)->exists() ? strtolower($id) : throw self::no('tenant_place', 'tenancy_id');
        }

        $day = $row->asked_on->toDateString();
        $found = $row->unit_id === null ? collect() : $in->where('from_on', '<=', $day)->where(fn ($q) => $q->whereNull('until_on')->orWhere('until_on', '>=', $day))->limit(2)->pluck('id');

        return $found->count() === 1 ? (string) $found->first() : throw self::no('tenant', 'tenancy_id');
    }

    private static function no(string $reason, string $field = 'form'): RentException
    {
        return new RentException($reason, [], $field, 'rent_repairs');
    }

    /** @param array<string, mixed> $meta */
    private static function log(string $what, RentRepair $repair, array $meta = []): void
    {
        Audit::record('home.rent.repair.'.$what, $repair, summary: __('rent_repairs.audit.'.$what, [], 'bn'), meta: $meta, business: (string) $repair->business_id);
    }
}
