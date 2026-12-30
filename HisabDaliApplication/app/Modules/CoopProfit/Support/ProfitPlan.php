<?php

namespace App\Modules\CoopProfit\Support;

use App\Models\Business;
use App\Models\JournalEntry;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\CoopMembers\Models\CoopShareMove;
use App\Modules\CoopMembers\Support\CoopBooks;
use App\Modules\CoopMembers\Support\CoopException;
use App\Modules\CoopMembers\Support\CoopSettings;
use App\Modules\CoopPassbook\Support\Passbook;
use App\Modules\CoopProfit\Models\ProfitPart;
use App\Modules\CoopProfit\Models\ProfitShare;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Modules\Stock\Support\Num;
use App\Modules\YearClose\Models\YearClose;
use App\Modules\YearClose\Support\FiscalYear;
use App\Modules\YearClose\Support\Years;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M49.05 What becomes of the profit of a closed year, worked out from the
 * books; it writes nothing.
 *
 *  1. the net profit of the closing (year_closes);
 *  2. keep(): what is kept back, and what makes good losses of earlier years;
 *     for a registered cooperative not below section 34 of the act of 2001;
 *  3. parts(): the rest for the members, by shares, by savings, by both, or
 *     equal. Shares count for every month at whose end they were held (or as
 *     they stood on the last day); savings by their average at the ends of
 *     the twelve months. Whoever left in between keeps the part for what was
 *     held then. A part changed by hand stands, and the others share what is
 *     left, so the sum is always the whole.
 *
 * Added by hand (batch 31).
 */
final class ProfitPlan
{
    public const CAPITAL = '3010';

    /** What members have still to get of shared profit, by party. */
    public const MEMBERS = '2210';

    /** What is kept back => its account. */
    public const ACCOUNTS = ['reserve' => '3070', 'bad' => '3080', 'dev' => '2220', 'other' => '3090'];

    public const WAYS = ['shares', 'savings', 'both', 'equal'];

    /** @throws CoopException not_closed, loss, zero */
    public static function close(Business $business, string $startsOn): YearClose
    {
        $close = Years::closed((string) $business->getKey(), $startsOn) ?? throw self::no('not_closed', ['year' => FiscalYear::name($startsOn)]);
        $close->profit_paisa < 0 && throw self::no('loss');
        $close->profit_paisa === 0 && throw self::no('zero');

        return $close;
    }

    // ------------------------------------------------------------ kept back

    /** What the law asks a registered cooperative to keep at least, in hundredths of a percent; nothing for others. @return array<string, int> */
    public static function least(Business $business, YearClose $close): array
    {
        if (! CoopSettings::registered($business)) {
            return [];
        }

        $law = (array) ProfitSettings::get('law');

        return ['reserve' => (int) $law['reserve']] + (self::lends($business, $close->ends_on->toDateString()) ? ['bad' => (int) $law['bad']] : []) + ['dev' => (int) $law['dev']];
    }

    /** Has the society lent anything up to the day? */
    public static function lends(Business $business, string $until): bool
    {
        return CoopBooks::lines($business, [Passbook::loanCode()])->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->where('l.debit', '>', 0)->where('l.entry_date', '<=', $until)
            ->where('e.entry_kind', '<>', JournalEntry::REVERSAL)->whereNotExists(fn ($q) => $q->selectRaw('1')->from('ledger_entries as r')->whereColumn('r.reverses_entry_id', 'e.id'))->exists();
    }

    /** Losses of closed years before this one that no shared profit has made good yet. */
    public static function losses(Business $business, YearClose $close): int
    {
        $lost = -(int) YearClose::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('state', YearClose::CLOSED)->where('ends_on', '<', $close->starts_on->toDateString())->where('profit_paisa', '<', 0)->sum('profit_paisa');
        $good = (int) ProfitShare::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('state', ProfitShare::BOOKED)->sum('losses_paisa');

        return max(0, $lost - $good);
    }

    /**
     * What stands in the form before anybody wrote something: the parts of the
     * law for a registered cooperative, nothing for the others.
     *
     * @return array<string, array{how: string, value: int}>
     */
    public static function propose(Business $business, YearClose $close): array
    {
        $rule = array_map(fn (int $bp) => ['how' => 'percent', 'value' => $bp], self::least($business, $close));
        $losses = $rule === [] ? 0 : self::leastLosses($business, $close, $close->profit_paisa - array_sum(array_map(fn (array $r) => self::sum($close->profit_paisa, $r), $rule)));

        return $rule + ($losses > 0 ? ['losses' => ['how' => 'sum', 'value' => $losses]] : []);
    }

    /** Half of what is left goes against old losses at a registered cooperative, as far as there are any. */
    private static function leastLosses(Business $business, YearClose $close, int $left): int
    {
        return CoopSettings::registered($business) ? min(self::losses($business, $close), Num::mulDiv(max(0, $left), (int) ProfitSettings::get('law.losses'), 10000)) : 0;
    }

    /**
     * The sums of what is kept back, checked, and what is left for the members.
     *
     * @param  array<string, array{how: string, value: int}>  $rule
     * @return array{profit: int, reserve: int, bad: int, dev: int, other: int, losses: int, members: int}
     *
     * @throws CoopException kind_first, too_much, least, other_most, other_name, losses_none, losses_most, losses_least
     */
    public static function keep(Business $business, YearClose $close, array $rule, ?string $otherName): array
    {
        $profit = $close->profit_paisa;
        CoopSettings::of($business)['kind'] === null && throw self::no('kind_first', [], 'coop');
        $out = ['profit' => $profit];

        foreach (array_keys(self::ACCOUNTS) as $part) {
            // More than the whole is never right, and a huge number cannot be multiplied.
            ($rule[$part]['how'] ?? null) === 'percent' && (int) $rule[$part]['value'] > 10000 && throw self::no('too_much', ['sum' => Money::show($profit)], $part);
            $out[$part] = self::sum($profit, $rule[$part] ?? null);
        }

        $left = $profit - $out['reserve'] - $out['bad'] - $out['dev'] - $out['other'];
        $left < 0 && throw self::no('too_much', ['sum' => Money::show($profit)], 'reserve');

        foreach (self::least($business, $close) as $part => $bp) {
            $least = self::sum($profit, ['how' => 'percent', 'value' => $bp]);
            $out[$part] < $least && throw self::no('least', ['part' => (string) __('coop_profit.parts.'.$part), 'percent' => Display::number($bp / 100), 'sum' => Money::show($least)], $part);
        }

        if ($out['other'] > 0) {
            blank($otherName) && throw self::no('other_name', [], 'other_name');
            $most = self::sum($profit, ['how' => 'percent', 'value' => (int) ProfitSettings::get('law.other_most')]);
            CoopSettings::registered($business) && $out['other'] > $most && throw self::no('other_most', ['percent' => Display::number((int) ProfitSettings::get('law.other_most') / 100), 'sum' => Money::show($most)], 'other');
        }

        $out['losses'] = self::sum($left, $rule['losses'] ?? null);

        if ($out['losses'] > 0) {
            $open = self::losses($business, $close);
            $open === 0 && throw self::no('losses_none', [], 'losses');
            $out['losses'] > min($open, $left) && throw self::no('losses_most', ['sum' => Money::show(min($open, $left))], 'losses');
        }

        $least = self::leastLosses($business, $close, $left);
        $out['losses'] < $least && throw self::no('losses_least', ['sum' => Money::show($least)], 'losses');

        return $out + ['members' => $left - $out['losses']];
    }

    /** @param array{how: string, value: int}|null $rule */
    public static function sum(int $of, ?array $rule): int
    {
        return $rule === null ? 0 : ($rule['how'] === 'percent' ? Num::mulDiv($of, (int) $rule['value'], 10000) : (int) $rule['value']);
    }

    // ---------------------------------------------------------- the members

    /**
     * Everybody's part, by number: members of the last day of the year, and
     * those who held something in it.
     *
     * @return Collection<int, object{id: string, name: string, number: ?int, former: bool, shares: int, share_months: int, saving: int, by_shares: int, by_savings: int, ruled: ?int, paisa: int, changed: bool, why: ?string}>
     *
     * @throws CoopException way_first, no_shares, no_savings, no_members, changed_more, changed_rest
     */
    public static function parts(Business $business, ProfitShare $draft, int $sum): Collection
    {
        $sum > 0 && $draft->way === null && throw self::no('way_first', [], 'way');
        $ends = self::monthEnds($draft->starts_on->toDateString());
        $shares = self::shares($business, $ends);
        $savings = self::savings($business, $ends);
        $then = self::membersOn($business, $draft->ends_on->toDateString());
        $changes = $draft->parts()->whereNotNull('set_paisa')->get()->keyBy(fn (ProfitPart $p) => (string) $p->party_id);
        $people = Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('id', collect([...array_keys($shares), ...array_keys($savings), ...$then, ...$changes->keys()->all()])->unique())->get(['id', 'name', 'business_id'])->keyBy(fn (Party $p) => (string) $p->getKey());
        $numbers = DB::table('community_people')->where('business_id', $business->getKey())->whereIn('party_id', $people->keys())->pluck('number', 'party_id');
        $ids = $people->keys()->sortBy(fn (string $id) => [$numbers[$id] ?? PHP_INT_MAX, $people[$id]->name, $id])->values()->all();
        $weights = [
            'shares' => self::ordered($ids, array_map(fn (array $s) => $draft->shares_by === 'end' ? $s['end'] : $s['months'], $shares)),
            'savings' => self::ordered($ids, array_map(fn (array $s) => $s['all'], $savings)),
            'equal' => self::ordered($ids, array_fill_keys($then, 1)),
        ];
        $set = $changes->map(fn (ProfitPart $p) => $p->set_paisa)->all();
        $ruled = $changes->isEmpty() ? null : self::ruled($draft, $weights, $sum, []);
        $given = self::ruled($draft, $weights, $sum, $set);
        $now = array_flip($then);

        return collect($ids)->map(function (string $id) use ($people, $numbers, $shares, $savings, $changes, $set, $ruled, $given, $now, $draft) {
            [$a, $b] = $given[$id] ?? [0, 0];
            $changed = array_key_exists($id, $set);

            return (object) ['id' => $id, 'name' => (string) $people[$id]->name, 'number' => isset($numbers[$id]) ? (int) $numbers[$id] : null, 'former' => ! isset($now[$id]),
                'shares' => $shares[$id]['end'] ?? 0, 'share_months' => $shares[$id]['months'] ?? 0, 'saving' => intdiv($savings[$id]['all'] ?? 0, 12), 'by_shares' => $a, 'by_savings' => $b,
                'ruled' => $changed ? array_sum($ruled[$id] ?? [0]) : null, 'paisa' => $changed ? $set[$id] : ($draft->way === 'equal' ? $a : $a + $b), 'changed' => $changed, 'why' => $changes->get($id)?->why];
        });
    }

    /** What the page showed, so that nothing else is written than what was looked at. @param array<string, int> $keep @param Collection<int, object> $parts */
    public static function seal(array $keep, Collection $parts): string
    {
        return sha1((string) json_encode([$keep, $parts->pluck('paisa', 'id')->all()]));
    }

    // ------------------------------------------------------------------ steps

    /**
     * By the rule, those with a sum of their own left out: [by shares, by savings]; equal stands in the first.
     *
     * @param  array<string, array<string, int>>  $weights
     * @param  array<string, int>  $set
     * @return array<string, array{0: int, 1: int}>
     */
    private static function ruled(ProfitShare $draft, array $weights, int $sum, array $set): array
    {
        $left = $sum - array_sum($set);
        $left < 0 && throw self::no('changed_more', ['sum' => Money::show($sum)], 'parts');

        if ($left === 0) {
            return [];
        }

        $free = array_map(fn (array $w) => array_diff_key($w, $set), $weights);
        $pools = match ($draft->way) {
            'shares' => ['shares' => $left],
            'savings' => ['savings' => $left],
            'both' => ['shares' => Num::mulDiv($left, (int) $draft->shares_bp, 10000)],
            default => ['equal' => $left],
        };
        $draft->way === 'both' && $pools['savings'] = $left - $pools['shares'];
        $out = [];

        foreach (array_filter($pools) as $pool => $paisa) {
            $got = Split::by($paisa, $free[$pool]);
            $got === [] && throw self::no($set === [] ? ['shares' => 'no_shares', 'savings' => 'no_savings', 'equal' => 'no_members'][$pool] : 'changed_rest', ['sum' => Money::show($paisa)], 'parts');

            foreach ($got as $id => $part) {
                $out[$id] ??= [0, 0];
                $out[$id][$pool === 'savings' ? 1 : 0] += $part;
            }
        }

        return $out;
    }

    /** Weights above nothing, in the order of the list. @param list<string> $ids @param array<string, int> $weights @return array<string, int> */
    private static function ordered(array $ids, array $weights): array
    {
        return array_filter(array_replace(array_fill_keys($ids, 0), $weights), fn (int $w) => $w > 0);
    }

    /** The last day of each of the twelve months. @return list<string> */
    private static function monthEnds(string $startsOn): array
    {
        $first = CarbonImmutable::parse($startsOn);

        return array_map(fn (int $n) => $first->addMonthsNoOverflow($n)->endOfMonth()->toDateString(), range(0, 11));
    }

    /** Shares at the end of the year, and added up over the ends of its months. @param list<string> $ends @return array<string, array{end: int, months: int}> */
    private static function shares(Business $business, array $ends): array
    {
        $rows = CoopShareMove::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->standing()->where('on_day', '<=', end($ends))->toBase()->groupByRaw('party_id, '.self::monthEnd('on_day'))->selectRaw('party_id, '.self::monthEnd('on_day').' as day, sum(count) as n')->get();

        return array_map(fn (array $m) => ['end' => max(0, end($m)), 'months' => array_sum(array_map(fn (int $n) => max(0, $n), $m))], self::atEnds($rows, $ends));
    }

    /** Savings at the ends of the months, added up (a twelfth is the average). @param list<string> $ends @return array<string, array{all: int}> */
    private static function savings(Business $business, array $ends): array
    {
        $rows = CoopBooks::lines($business, [CoopBooks::SAVINGS])->whereNotNull('l.party_id')->where('l.entry_date', '<=', end($ends))->groupByRaw('l.party_id, '.self::monthEnd('l.entry_date'))->selectRaw('l.party_id, '.self::monthEnd('l.entry_date').' as day, sum(l.credit) - sum(l.debit) as n')->get();

        return array_map(fn (array $m) => ['all' => array_sum(array_map(fn (int $n) => max(0, $n), $m))], self::atEnds($rows, $ends));
    }

    /** The last day of the month of a column: a year of the books begins and ends with a month, so one row for a month is enough. */
    private static function monthEnd(string $column): string
    {
        return "(date_trunc('month', {$column}) + interval '1 month - 1 day')::date";
    }

    /** What stood at the end of each month, from what moved in each month. @param Collection<int, object> $rows @param list<string> $ends @return array<string, list<int>> party => twelve figures; who held nothing then is not in it */
    private static function atEnds(Collection $rows, array $ends): array
    {
        $out = [];

        foreach ($rows as $row) {
            $day = substr((string) $row->day, 0, 10);
            $party = (string) $row->party_id;
            $out[$party] ??= array_fill(0, 12, 0);

            foreach ($ends as $i => $end) {
                $day <= $end && $out[$party][$i] += (int) $row->n;
            }
        }

        return array_filter($out, fn (array $m) => array_filter($m) !== []);
    }

    /** Ids of the members of a day (as SocietyReport::held counts them). @return list<string> */
    private static function membersOn(Business $business, string $day): array
    {
        return DB::table('party_roles as r')->join('parties as p', 'p.id', '=', 'r.party_id')->leftJoin('community_people as c', 'c.party_id', '=', 'p.id')->where('p.business_id', $business->getKey())->where('r.role_key', People::MEMBER)
            ->whereRaw("coalesce(c.member_since, (r.created_at at time zone 'UTC' at time zone 'Asia/Dhaka')::date) <= ?", [$day])->where(fn ($q) => $q->whereNull('c.member_until')->orWhere('c.member_until', '>', $day))
            ->where(fn ($q) => $q->whereNull('r.archived_at')->orWhereNotNull('c.member_until'))->distinct()->pluck('p.id')->map(strval(...))->all();
    }

    /** @param array<string, string|int> $values */
    public static function no(string $reason, array $values = [], string $field = 'coop'): CoopException
    {
        return new CoopException($reason, $values, $field, 'coop_profit');
    }
}
