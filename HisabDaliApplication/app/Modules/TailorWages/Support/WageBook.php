<?php

namespace App\Modules\TailorWages\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\TailorWages\Models\TailorWagePayment;
use App\Modules\TailorWages\Models\TailorWageRun;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * M62.04 What tailors are owed, read from the ledger: 2020 of the person out
 * of the two vouchers of these pages only, so that wages of another module
 * for the same person are not mixed in. Below zero is money he had before his
 * work was reckoned ("আগাম"); the next reckoning takes it off by itself.
 * What Payroll or another page gave him out of the same account is gone here
 * as well: nobody is owed more than all his books say. Added by hand (batch 38).
 */
final class WageBook
{
    public const TYPES = ['tailor_wage', 'tailor_wage_pay'];

    public const OWED = '2020';

    public const COST = '5140';

    /** One at a time for everything that writes wages of a shop. @template T @param Closure(): T $do @return T */
    public static function locked(Business|string $business, Closure $do): mixed
    {
        return DB::transaction(function () use ($business, $do) {
            self::lock($business instanceof Business ? (string) $business->getKey() : $business);

            return $do();
        });
    }

    public static function lock(string $businessId): void
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['tailor.wages:'.$businessId]);
    }

    /** @param list<string>|null $partyIds null = everybody @return array<string, int> party id => paisa; below zero = had before */
    public static function owed(string $businessId, ?array $partyIds = null): array
    {
        return array_filter(array_map(fn (array $b) => $b['own'] > 0 ? max(0, min($b['own'], $b['all'])) : $b['own'], self::sums($businessId, $partyIds)));
    }

    /** Wages of these pages that were given from another page (Payroll). */
    public static function elsewhere(string $businessId, string $partyId): int
    {
        $b = self::sums($businessId, [$partyId])[$partyId] ?? ['own' => 0, 'all' => 0];

        return $b['own'] > 0 ? $b['own'] - max(0, min($b['own'], $b['all'])) : 0;
    }

    /** 2020 of each who has wages here: from these two vouchers, and altogether. @param list<string>|null $partyIds @return array<string, array{own: int, all: int}> */
    private static function sums(string $businessId, ?array $partyIds): array
    {
        $own = "v.voucher_type in ('".implode("', '", self::TYPES)."')";

        return DB::table('ledger_lines as l')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->leftJoin('vouchers as v', 'v.id', '=', 'e.voucher_id')->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->where('l.business_id', $businessId)->where('a.code', self::OWED)->whereNotNull('l.party_id')->when($partyIds !== null, fn ($q) => $q->whereIn('l.party_id', $partyIds))
            ->groupBy('l.party_id')->havingRaw("count(*) filter (where {$own}) > 0")->selectRaw("l.party_id::text as party, coalesce(sum(l.credit - l.debit) filter (where {$own}), 0) as own, sum(l.credit - l.debit) as whole")->get()
            ->mapWithKeys(fn ($r) => [$r->party => ['own' => (int) $r->own, 'all' => (int) $r->whole]])->all();
    }

    public static function owedTo(string $businessId, string $partyId): int
    {
        return self::owed($businessId, [$partyId])[$partyId] ?? 0;
    }

    /** How a reckoning stands with the money: owed before it (below zero: had before), given since and before the next one, left. @return array{before: int, paid: int, left: int} */
    public static function around(TailorWageRun $run): array
    {
        $runs = fn () => TailorWageRun::query()->withoutGlobalScope('business')->where('party_id', $run->party_id)->standing()->whereKeyNot($run->getKey());
        $pays = fn () => TailorWagePayment::query()->withoutGlobalScope('business')->where('party_id', $run->party_id)->whereHas('voucher', fn ($q) => $q->withoutGlobalScope('business')->where('status', Voucher::POSTED));
        $next = $runs()->where('created_at', '>', $run->created_at)->min('created_at');
        $before = (int) $runs()->where('created_at', '<=', $run->created_at)->sum('total_paisa') - (int) $pays()->where('created_at', '<', $run->created_at)->sum('amount_paisa');
        $paid = (int) $pays()->where('created_at', '>=', $run->created_at)->when($next !== null, fn ($q) => $q->where('created_at', '<', $next))->sum('amount_paisa');

        return ['before' => $before, 'paid' => $paid, 'left' => $before + $run->total_paisa - $paid];
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }
}
