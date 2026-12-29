<?php

namespace App\Modules\WorkWages\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\WorkWages\Models\WorkWageRun;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * M70.03, M71.03, M72.03 What somebody is owed for his work in one trade,
 * read from the ledger: 2020 of the person (2010 of a contractor) out of the
 * vouchers of these pages only, so that wages of another module for the same
 * person are not mixed in; in a brick kiln also what was taken off for money
 * given ahead (brick_dadon_off). Below zero is money he had before his work
 * was reckoned ("আগাম"); the next reckoning takes it off by itself. What
 * another page gave out of the same account is gone here as well: nobody is
 * owed more than all the books say. Added by hand (batch 42).
 */
final class WageBook
{
    /** The staff, and a contractor. */
    public const OWED = '2020';

    public const OWED_CONTRACT = '2010';

    public const COST = '5140';

    /** @return list<string> voucher types that say what is owed in this trade */
    public static function types(string $trade): array
    {
        $t = Trades::get($trade);

        return [$t['wage'], $t['pay'], ...($trade === Trades::BRICK ? ['brick_dadon_off'] : [])];
    }

    /**
     * One at a time for everything that reckons or pays wages of a trade. Take
     * it before the row of the business and before rows of entries.
     *
     * @template T
     *
     * @param  Closure(): T  $do
     * @return T
     */
    public static function locked(Business|string $business, string $trade, Closure $do): mixed
    {
        return DB::transaction(function () use ($business, $trade, $do) {
            self::lock($business instanceof Business ? (string) $business->getKey() : $business, $trade);

            return $do();
        });
    }

    public static function lock(string $businessId, string $trade): void
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['work.wages:'.Trades::get($trade)['module'].':'.$businessId]);
    }

    /** @param list<string>|null $partyIds null = everybody @return array<string, int> party id => paisa; below zero = had before */
    public static function owed(string $businessId, string $trade, ?array $partyIds = null): array
    {
        return array_filter(array_map(fn (array $b) => $b['own'] > 0 ? max(0, min($b['own'], $b['all'])) : $b['own'], self::sums($businessId, $trade, $partyIds)));
    }

    public static function owedTo(string $businessId, string $trade, string $partyId): int
    {
        return self::owed($businessId, $trade, [$partyId])[strtolower($partyId)] ?? 0;
    }

    /** Wages of these pages that were given from another page (Payroll, paying a supplier). */
    public static function elsewhere(string $businessId, string $trade, string $partyId): int
    {
        $b = self::sums($businessId, $trade, [$partyId])[strtolower($partyId)] ?? ['own' => 0, 'all' => 0];

        return $b['own'] > 0 ? $b['own'] - max(0, min($b['own'], $b['all'])) : 0;
    }

    /** What is owed to each who has wages here: from these vouchers, and altogether on the accounts they use for him. @param list<string>|null $partyIds @return array<string, array{own: int, all: int}> */
    private static function sums(string $businessId, string $trade, ?array $partyIds): array
    {
        $own = "v.voucher_type in ('".implode("', '", self::types($trade))."')";
        $rows = DB::table('ledger_lines as l')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->leftJoin('vouchers as v', 'v.id', '=', 'e.voucher_id')->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->where('l.business_id', $businessId)->whereIn('a.code', [self::OWED, self::OWED_CONTRACT])->whereNotNull('l.party_id')->when($partyIds !== null, fn ($q) => $q->whereIn('l.party_id', $partyIds))
            ->groupBy('l.party_id', 'a.code')->havingRaw("count(*) filter (where {$own}) > 0")->selectRaw("l.party_id::text as party, coalesce(sum(l.credit - l.debit) filter (where {$own}), 0) as own, sum(l.credit - l.debit) as whole")->get();
        $out = [];

        foreach ($rows as $r) {
            $out[$r->party] = ['own' => ($out[$r->party]['own'] ?? 0) + (int) $r->own, 'all' => ($out[$r->party]['all'] ?? 0) + (int) $r->whole];
        }

        return $out;
    }

    /** How a reckoning stands with the money: owed before it (below zero: had before), given or taken off since and before the next one, left. @return array{before: int, paid: int, left: int} */
    public static function around(WorkWageRun $run): array
    {
        $runs = fn () => WorkWageRun::query()->withoutGlobalScope('business')->where('business_id', $run->business_id)->where('trade', $run->trade)->where('party_id', $run->party_id)->standing()->whereKeyNot($run->getKey());
        // Money given, and in a brick kiln what was taken off for money given ahead.
        $away = fn () => Voucher::query()->withoutGlobalScope('business')->where('business_id', $run->business_id)->where('party_id', $run->party_id)->where('status', Voucher::POSTED)->whereIn('voucher_type', array_diff(self::types($run->trade), [Trades::get($run->trade)['wage']]));
        $next = $runs()->where('created_at', '>', $run->created_at)->min('created_at');
        $before = (int) $runs()->where('created_at', '<=', $run->created_at)->sum('total_paisa') - (int) $away()->where('created_at', '<', $run->created_at)->sum('total_paisa');
        $paid = (int) $away()->where('created_at', '>=', $run->created_at)->when($next !== null, fn ($q) => $q->where('created_at', '<', $next))->sum('total_paisa');

        return ['before' => $before, 'paid' => $paid, 'left' => $before + $run->total_paisa - $paid];
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }
}
