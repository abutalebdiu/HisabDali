<?php

namespace App\Modules\RentAdvances\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Properties\Support\RentSettings;
use App\Modules\RentMoney\Support\RentBooks;
use App\Modules\RentMoney\Support\RentEntries;
use App\Modules\RentTerms\Support\Agreements;
use App\Modules\Tenants\Models\RentTenancy;
use App\Modules\Tenants\Support\Tenancies;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M55.05 The advances of a landlord: agreed, received, held and still to
 * come, and who left with an open account. Everything is read from the books
 * (RentBooks) and the agreements; it writes nothing. Added by hand (batch
 * 34).
 */
final class Advances
{
    /** Entries that belong to the page of the advance. */
    public const TYPES = ['rent_advance', 'rent_advance_back', 'rent_set_off', 'rent_start', 'rent_move', 'rent_back'];

    /** Entries that are money, each with a receipt. */
    public const MONEY = ['rent_advance', 'rent_advance_back', 'rent_back'];

    /**
     * One row for each account (person and unit): everybody who rents now and
     * whoever left while an advance is held.
     *
     * @return Collection<int, object{tenancy: RentTenancy, agreed: int, held: int, left: int}>
     */
    public static function rows(Business $business): Collection
    {
        $held = RentBooks::advances($business);
        $received = self::received($business);

        return self::accounts($business)->filter(fn (RentTenancy $t) => $t->isNow() || ($held[RentBooks::key($t)] ?? 0) !== 0)->map(function (RentTenancy $t) use ($held, $received) {
            $key = RentBooks::key($t);
            $agreed = $t->isNow() ? self::agreed($t) : 0;

            return (object) ['tenancy' => $t, 'agreed' => $agreed, 'held' => $held[$key] ?? 0, 'left' => max(0, $agreed - ($received[(string) $t->getKey()] ?? 0))];
        })->values();
    }

    /** What is held and still to come of one tenant. @return object{tenancy: RentTenancy, agreed: int, held: int, left: int} */
    public static function row(RentTenancy $tenancy): object
    {
        $agreed = $tenancy->isNow() ? self::agreed($tenancy) : 0;

        return (object) ['tenancy' => $tenancy, 'agreed' => $agreed, 'held' => RentBooks::advance($tenancy), 'left' => max(0, $agreed - (self::received(Business::query()->findOrFail($tenancy->business_id), $tenancy)[(string) $tenancy->getKey()] ?? 0))];
    }

    /** Left, and the account is not at zero yet. @return Collection<int, object{tenancy: RentTenancy, held: int, due: int}> */
    public static function open(Business $business): Collection
    {
        [$held, $due] = [RentBooks::advances($business), RentBooks::dues($business)];

        return self::accounts($business)->reject(fn (RentTenancy $t) => $t->isNow() || (($held[RentBooks::key($t)] ?? 0) === 0 && ($due[RentBooks::key($t)] ?? 0) === 0))
            ->map(fn (RentTenancy $t) => (object) ['tenancy' => $t, 'held' => $held[RentBooks::key($t)] ?? 0, 'due' => $due[RentBooks::key($t)] ?? 0])->values();
    }

    /** The one before, when a tenant came here from another unit and the account still stands there. @return object{tenancy: RentTenancy, held: int, due: int}|null */
    public static function behind(RentTenancy $tenancy): ?object
    {
        $old = $tenancy->isNow() ? RentTenancy::query()->withoutGlobalScope('business')->where('business_id', $tenancy->business_id)->where('party_id', $tenancy->party_id)->where('unit_id', '<>', $tenancy->unit_id)
            ->whereDate('until_on', $tenancy->from_on->subDay()->toDateString())->with(['unit.house', 'party'])->latest('created_at')->first() : null;

        if ($old === null || Tenancies::query(Business::query()->findOrFail($tenancy->business_id))->now()->where('party_id', $old->party_id)->where('unit_id', $old->unit_id)->exists()) {
            return null;
        }

        [$held, $due] = [RentBooks::advance($old), RentBooks::due($old)];

        return $held === 0 && $due === 0 ? null : (object) ['tenancy' => $old, 'held' => $held, 'due' => $due];
    }

    private static function agreed(RentTenancy $tenancy): int
    {
        return (int) (Agreements::on($tenancy, max(RentSettings::today(), $tenancy->from_on->toDateString()))?->content()['advance'] ?? 0);
    }

    /** The last tenancy of each person in a unit, by house and unit. @return Collection<int, RentTenancy> */
    private static function accounts(Business $business): Collection
    {
        return Tenancies::query($business)->with(['party', 'unit.house', 'agreements.rents'])->orderByRaw('until_on is not null')->orderByDesc('until_on')->orderByDesc('from_on')->get()
            ->unique(fn (RentTenancy $t) => RentBooks::key($t))->sort(fn (RentTenancy $a, RentTenancy $b) => strnatcasecmp($a->unit->fullLabel(), $b->unit->fullLabel()) ?: strcmp((string) $a->party?->name, (string) $b->party?->name))->values();
    }

    /**
     * What came in as an advance for each tenancy, also before HisabDali or from another unit, whatever became of it.
     * Of somebody who came back only what is left of the time before counts: the rest was given back or used then.
     *
     * @return array<string, int> tenancy id => paisa
     */
    private static function received(Business $business, ?RentTenancy $one = null): array
    {
        $rows = DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->join('vouchers as v', 'v.id', '=', 'e.voucher_id')
            ->where('l.business_id', $business->getKey())->where('a.code', '2140')->where('v.status', Voucher::POSTED)
            ->when($one !== null, fn ($q) => $q->where('l.party_id', $one->party_id)->where('l.asset_id', $one->unit_id))
            ->groupBy('l.party_id', 'l.asset_id')->groupByRaw("v.meta->>'tenancy_id'")
            ->selectRaw("l.party_id, l.asset_id, v.meta->>'tenancy_id' as tenancy, SUM(l.credit - l.debit) as net, SUM(CASE WHEN v.voucher_type IN ('rent_advance', 'rent_start', 'rent_move') THEN l.credit ELSE 0 END) as came")->get()->groupBy(fn ($r) => RentBooks::key((string) $r->party_id, $r->asset_id));

        $tenancies = $one !== null ? collect([$one]) : Tenancies::query($business)->get();

        return $tenancies->mapWithKeys(function (RentTenancy $t) use ($rows) {
            [$own, $before] = ($rows[RentBooks::key($t)] ?? collect())->partition(fn ($r) => $r->tenancy === (string) $t->getKey());

            return [(string) $t->getKey() => (int) $own->sum('came') + max(0, (int) $before->sum('net'))];
        })->all();
    }

    /** An entry of the account of a tenant that belongs here. */
    public static function voucher(Business $business, string $id, array $types = self::TYPES): Voucher
    {
        return Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('voucher_type', array_intersect($types, RentEntries::TYPES))->with(['lines.account', 'party'])->findOrFail($id);
    }

    /** The tenancy an entry was written for: the one it names, else the last one of the person in that unit. */
    public static function tenancyOf(Business $business, Voucher $voucher): ?RentTenancy
    {
        $all = Tenancies::query($business)->where('party_id', $voucher->party_id)->where('unit_id', $voucher->asset_id)->with(['party', 'unit.house'])->orderByDesc('from_on')->get();

        return $all->firstWhere('id', $voucher->metaValue('tenancy_id')) ?? $all->first();
    }
}
