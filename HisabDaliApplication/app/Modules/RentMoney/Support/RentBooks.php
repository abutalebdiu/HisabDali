<?php

namespace App\Modules\RentMoney\Support;

use App\Models\Business;
use App\Modules\RentMoney\Support\Types\RentType;
use App\Modules\Tenants\Models\RentTenancy;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M55 What the books say of the tenants: what each owes (1100) and the
 * advance held (2140), by person and unit. Reading only, always from the
 * ledger, whole paisa.
 *
 * due above 0 = the tenant owes; below 0 = paid ahead. advance above 0 = the
 * landlord has to give it back. The account of a tenancy is the pair of
 * person and unit, so one person with a flat and a shop has two; somebody who
 * comes back to the same unit goes on with the same one. Entries on a person
 * without a unit (the general pages) stand under the unit ''. Added by hand
 * (batch 34).
 */
final class RentBooks
{
    public static function due(RentTenancy $tenancy, ?string $asOf = null): int
    {
        return self::sum($tenancy, RentType::DUE, $asOf);
    }

    public static function advance(RentTenancy $tenancy, ?string $asOf = null): int
    {
        return -self::sum($tenancy, RentType::ADVANCE, $asOf);
    }

    /** What everybody owes. @return array<string, int> key(party, unit) => paisa, without those at zero */
    public static function dues(Business $business, ?string $asOf = null): array
    {
        return self::all($business, RentType::DUE, $asOf);
    }

    /** Every advance held. @return array<string, int> key(party, unit) => paisa, without those at zero */
    public static function advances(Business $business, ?string $asOf = null): array
    {
        return array_map(fn (int $s) => -$s, self::all($business, RentType::ADVANCE, $asOf));
    }

    public static function key(RentTenancy|string $party, ?string $unit = null): string
    {
        return $party instanceof RentTenancy ? $party->party_id.'|'.$party->unit_id : $party.'|'.$unit;
    }

    /**
     * What moved on both accounts of a tenancy, the oldest first, with what
     * stands after each. An entry taken back and its taking back are both here
     * unless $clean.
     *
     * @return list<array{day: string, type: string, voucher_id: ?string, number: ?string, due: int, advance: int, due_after: int, advance_after: int}>
     */
    public static function moves(RentTenancy $tenancy, ?string $from = null, ?string $until = null, bool $clean = true): array
    {
        $rows = self::lines((string) $tenancy->business_id, [RentType::DUE, RentType::ADVANCE])->where('l.party_id', $tenancy->party_id)->where('l.asset_id', $tenancy->unit_id)
            ->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->leftJoin('vouchers as v', 'v.id', '=', 'e.voucher_id')
            ->when($clean, fn (Builder $q) => $q->where(fn (Builder $q) => $q->whereNull('v.id')->orWhere('v.status', 'posted')))
            ->when($until !== null, fn (Builder $q) => $q->where('l.entry_date', '<=', $until))
            ->groupBy('e.id', 'e.posted_at', 'l.entry_date', 'v.id', 'v.voucher_type', 'v.number')->orderBy('l.entry_date')->orderBy('e.posted_at')->orderBy('e.id')
            ->selectRaw('l.entry_date as day, v.id as voucher_id, CASE WHEN v.meta->>\'from_general\' IS NULL THEN v.voucher_type ELSE \'rent_general\' END as type, v.number, SUM(CASE WHEN a.code = ? THEN l.debit - l.credit ELSE 0 END) as due, SUM(CASE WHEN a.code = ? THEN l.credit - l.debit ELSE 0 END) as advance', [RentType::DUE, RentType::ADVANCE])->get();
        $due = $advance = 0;
        $out = [];

        foreach ($rows as $r) {
            $due += (int) $r->due;
            $advance += (int) $r->advance;

            if ($from === null || substr((string) $r->day, 0, 10) >= $from) {
                $out[] = ['day' => substr((string) $r->day, 0, 10), 'type' => (string) ($r->type ?? 'other'), 'voucher_id' => $r->voucher_id, 'number' => $r->number, 'due' => (int) $r->due, 'advance' => (int) $r->advance, 'due_after' => $due, 'advance_after' => $advance];
            }
        }

        return $out;
    }

    private static function sum(RentTenancy $tenancy, string $code, ?string $asOf): int
    {
        return (int) self::lines((string) $tenancy->business_id, [$code])->where('l.party_id', $tenancy->party_id)->where('l.asset_id', $tenancy->unit_id)
            ->when($asOf !== null, fn (Builder $q) => $q->where('l.entry_date', '<=', $asOf))->selectRaw('COALESCE(SUM(l.debit - l.credit), 0) as s')->value('s');
    }

    /** @return array<string, int> */
    private static function all(Business $business, string $code, ?string $asOf): array
    {
        return self::lines((string) $business->getKey(), [$code])->whereNotNull('l.party_id')->when($asOf !== null, fn (Builder $q) => $q->where('l.entry_date', '<=', $asOf))
            ->groupBy('l.party_id', 'l.asset_id')->havingRaw('SUM(l.debit) <> SUM(l.credit)')->selectRaw('l.party_id, l.asset_id, SUM(l.debit) - SUM(l.credit) as s')->get()
            ->mapWithKeys(fn ($r) => [self::key((string) $r->party_id, $r->asset_id) => (int) $r->s])->all();
    }

    /** @param list<string> $codes */
    private static function lines(string $businessId, array $codes): Builder
    {
        return DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $businessId)->whereIn('a.code', $codes);
    }
}
