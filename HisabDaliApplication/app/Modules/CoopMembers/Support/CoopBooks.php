<?php

namespace App\Modules\CoopMembers\Support;

use App\Models\Business;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** M49 What the ledger says of the members, by account code and party, in paisa. Read only. Added by hand (batch 30). */
final class CoopBooks
{
    public const SAVINGS = '2200';

    public const SHARES = '3060';

    public const FEES = '4977';

    public const FINES = '4978';

    /** Credit less debit of one member on an account: what the society holds of him, or got from him. */
    public static function of(Party $party, string $code): int
    {
        return self::all((string) $party->business_id, $code, [(string) $party->getKey()])[(string) $party->getKey()] ?? 0;
    }

    /** Credit less debit by member. @param list<string>|null $partyIds null: everybody @return array<string, int> party id => paisa */
    public static function all(Business|string $business, string $code, ?array $partyIds = null, ?string $until = null): array
    {
        return self::lines($business, [$code])->whereNotNull('l.party_id')->when($partyIds !== null, fn (Builder $q) => $q->whereIn('l.party_id', $partyIds))->when($until !== null, fn (Builder $q) => $q->where('l.entry_date', '<=', $until))
            ->groupBy('l.party_id')->selectRaw('l.party_id, coalesce(sum(l.credit), 0) - coalesce(sum(l.debit), 0) as n')->pluck('n', 'party_id')->map(fn ($n) => (int) $n)->all();
    }

    /** Lines of the ledger (l) on some accounts (a). @param list<string> $codes */
    public static function lines(Business|string $business, array $codes): Builder
    {
        return DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $business instanceof Business ? $business->getKey() : $business)->whereIn('a.code', $codes);
    }
}
