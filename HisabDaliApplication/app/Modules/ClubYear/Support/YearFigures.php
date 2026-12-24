<?php

namespace App\Modules\ClubYear\Support;

use App\Models\Account;
use App\Models\Business;
use App\Modules\ClubGifts\Models\ClubGift;
use App\Modules\ClubGifts\Models\ClubGrant;
use App\Modules\ClubGifts\Models\ClubThing;
use App\Modules\ClubGifts\Support\Gifts;
use App\Modules\ClubGifts\Support\Grants;
use App\Modules\Committees\Models\Committee;
use App\Modules\Committees\Models\CommitteePerson;
use App\Modules\Committees\Support\Committees;
use App\Modules\CommunityWorks\Support\WorkReport;
use App\Modules\CommunityWorks\Support\Works;
use App\Modules\Funds\Support\FundReport;
use App\Modules\Meetings\Models\Meeting;
use App\Modules\Meetings\Models\MeetingDecision;
use App\Modules\YearClose\Support\YearBooks;
use App\Modules\YearClose\Support\Years;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M51.05 Every figure of the annual report of one year, read from the books
 * and the lists: this array is what a final report keeps. Paisa; names of
 * accounts in both languages. No sum of one giver and no name of a giver
 * stands here: of those who may be named only the ids, and whether they may
 * is asked again whenever the page opens. Reads only. Added by hand (batch 32).
 */
final class YearFigures
{
    /** What comes from the books: when one of these differs, the books changed. */
    private const BOOKS = ['heads', 'receipts', 'accounts', 'funds', 'works', 'grants', 'sheet', 'gave'];

    /**
     * @param  array{name: string, starts_on: string, ends_on: string}  $year
     * @param  list<string>  $decisions  ids of the decisions to print
     * @return array<string, mixed>
     */
    public static function read(Business $business, array $year, array $decisions = [], bool $names = false): array
    {
        [$id, $from, $end] = [(string) $business->getKey(), $year['starts_on'], $year['ends_on']];
        $until = min($end, YearBooks::today());
        $money = FundReport::month($business, $from, $until);
        $balances = YearBooks::balances($id, $until);
        $receipts = [];

        foreach (['in', 'out'] as $side) {
            $receipts[$side] = [];

            foreach ($money as $fund) {
                foreach ($fund[$side] as $head) {
                    $code = (string) ($head['code'] ?? $head['key']);
                    $receipts[$side][$code] = ($receipts[$side][$code] ?? 0) + $head['paisa'];
                }
            }

            arsort($receipts[$side]);
            $receipts[$side] = array_map(fn ($code, int $paisa) => ['code' => (string) $code, 'paisa' => $paisa], array_keys($receipts[$side]), $receipts[$side]);
        }

        $carry = YearBooks::carry($balances, YearBooks::result($balances)['profit']);

        return [
            'until' => $until,
            'closed' => Years::closed($id, $from) !== null,
            'names' => Account::query()->withoutGlobalScope('business')->where('business_id', $id)->whereIn('id', self::lines($id)->where('l.entry_date', '<=', $until)->distinct()->select('l.account_id'))->get(['code', 'name_bn', 'name_en'])->mapWithKeys(fn (Account $a) => ['c'.$a->code => [(string) $a->name_bn, (string) $a->name_en]])->all(),
            'committees' => self::committees($business, $from, $until),
            'meetings' => self::meetings($business, $from, $until, $decisions),
            'members' => self::members($id, $from, $until),
            'heads' => self::heads($id, $from, $until),
            'receipts' => $receipts,
            'accounts' => self::accounts($id, $from, $until),
            'funds' => array_map(fn (array $f) => ['name' => $f['fund_id'] === null ? null : $f['name']] + array_map(fn (string $k) => $f[$k], array_combine($k = ['opening', 'in_total', 'out_total', 'moved_in', 'moved_out', 'closing'], $k)), $money),
            'works' => array_map(fn (array $w) => ['name' => $w['id'] === null ? null : $w['name'], 'budget' => $w['budget'], 'given' => $w['given'], 'spent' => $w['spent']], WorkReport::table($business, Works::PROGRAM, $from, $until)['rows']),
            'grants' => self::grants($business, $from, $until),
            'things' => ClubThing::query()->withoutGlobalScope('business')->where('business_id', $id)->whereNull('cancelled_at')->whereBetween('got_on', [$from, $until])->orderBy('got_on')->orderBy('number')->get()->map(fn (ClubThing $t) => ['day' => $t->got_on->toDateString(), 'what' => (string) $t->what, 'much' => (string) $t->how_much])->all(),
            'sheet' => ['groups' => array_map(fn (array $rows) => array_map(fn (array $r) => ['code' => $r['code'], 'paisa' => $r['amount']], $rows), $carry['groups']), 'debit' => $carry['debit'], 'credit' => $carry['credit']],
            'gave' => Gifts::figures($business, $from, $until),
            'givers' => $names ? self::givers($business, $from, $until) : [],
        ];
    }

    /** Do the books still say what this report says? Words, names and lists of people are not asked. @param array<string, mixed> $a @param array<string, mixed> $b */
    public static function same(array $a, array $b): bool
    {
        return self::numbers(array_intersect_key($a, array_flip(self::BOOKS))) === self::numbers(array_intersect_key($b, array_flip(self::BOOKS)));
    }

    /**
     * Balance of the income and expense accounts within the days, without the entry that closes a year, and in the year before.
     *
     * @return array{income: list<array{code: string, paisa: int, before: int}>, expense: list<array{code: string, paisa: int, before: int}>}
     */
    private static function heads(string $id, string $from, string $until): array
    {
        $earlier = CarbonImmutable::parse($from)->subYearNoOverflow()->toDateString();
        $rows = self::lines($id)->whereIn('a.account_type', ['income', 'expense'])->where('l.is_closing', false)->whereBetween('l.entry_date', [$earlier, $until])->groupBy('a.code', 'a.account_type')->orderBy('a.code')
            ->selectRaw('a.code, a.account_type as side, sum(case when l.entry_date >= ? then l.debit - l.credit else 0 end) as now, sum(case when l.entry_date < ? then l.debit - l.credit else 0 end) as before', [$from, $from])->get();
        $out = ['income' => [], 'expense' => []];

        foreach ($rows as $row) {
            $sign = $row->side === 'income' ? -1 : 1;

            if ((int) $row->now !== 0 || (int) $row->before !== 0) {
                $out[$row->side][] = ['code' => (string) $row->code, 'paisa' => $sign * (int) $row->now, 'before' => $sign * (int) $row->before];
            }
        }

        return $out;
    }

    /** Cash, bank and wallets: what each had, got, gave and has; also what went from one to another. @return list<array{code: string, opening: int, in: int, out: int, closing: int}> */
    private static function accounts(string $id, string $from, string $until): array
    {
        return self::lines($id)->where('a.is_payment_account', true)->where('l.entry_date', '<=', $until)->groupBy('a.code')->orderBy('a.code')
            ->selectRaw('a.code, sum(case when l.entry_date < ? then l.debit - l.credit else 0 end) as opening, sum(case when l.entry_date >= ? then l.debit else 0 end) as came, sum(case when l.entry_date >= ? then l.credit else 0 end) as went', [$from, $from, $from])->get()
            ->map(fn ($r) => ['code' => (string) $r->code, 'opening' => (int) $r->opening, 'in' => (int) $r->came, 'out' => (int) $r->went, 'closing' => (int) $r->opening + (int) $r->came - (int) $r->went])
            ->filter(fn (array $r) => array_filter(array_slice($r, 1)) !== [])->values()->all();
    }

    /** Managing committees that sat in these days, with those who held a post then. @return list<array{name: string, from: string, until: ?string, seats: list<array{post: string, name: string}>}> */
    private static function committees(Business $business, string $from, string $until): array
    {
        return Committees::query($business)->where('kind', Committee::MANAGING)->where('from_on', '<=', $until)->where(fn ($q) => $q->whereNull('ended_on')->orWhere('ended_on', '>=', $from))->orderBy('from_on')->with('seats.party')->get()
            ->map(fn (Committee $c) => [
                'name' => (string) $c->name, 'from' => $c->from_on->toDateString(), 'until' => $c->ended_on?->toDateString(),
                'seats' => $c->seats->filter(fn (CommitteePerson $s) => $s->from_on->toDateString() <= $until && ($s->until_on === null || $s->until_on->toDateString() >= $from))->map(fn (CommitteePerson $s) => ['post' => (string) $s->post, 'name' => $s->name()])->values()->all(),
            ])->all();
    }

    /** Meetings that were held, by kind, and the decisions: how many, and the words of those that were ticked. @param list<string> $ticked @return array{kinds: array<string, int>, held: int, decided: int, words: list<array{number: string, day: string, words: string}>} */
    private static function meetings(Business $business, string $from, string $until, array $ticked): array
    {
        $kinds = self::held($business, $from, $until)->groupBy('kind')->selectRaw('kind, count(*) as n')->pluck('n', 'kind')->map(fn ($n) => (int) $n)->sortKeys()->all();
        $decisions = self::decisions($business, $from, $until);

        return ['kinds' => $kinds, 'held' => array_sum($kinds), 'decided' => $decisions->count(), 'words' => $decisions->whereIn('id', $ticked)->map(fn (MeetingDecision $d) => ['number' => $d->year.'/'.$d->serial, 'day' => $d->meeting->day->toDateString(), 'words' => (string) $d->words])->values()->all()];
    }

    /** Every decision of the meetings held in these days, the oldest first; for the form. @return Collection<int, MeetingDecision> */
    public static function decisions(Business $business, string $from, string $until): Collection
    {
        return MeetingDecision::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('meeting_id', self::held($business, $from, $until)->select('id'))->with('meeting')->orderBy('year')->orderBy('serial')->get();
    }

    private static function held(Business $business, string $from, string $until): EloquentBuilder
    {
        return Meeting::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('state', [Meeting::HELD, Meeting::APPROVED])->whereBetween('day', [$from, $until]);
    }

    /** Numbers only. Somebody whose first day nobody wrote was there from the start. @return array{start: int, joined: int, left: int, end: int} */
    private static function members(string $id, string $from, string $until): array
    {
        $since = 'c.member_since';
        $left = "coalesce(c.member_until, (r.archived_at at time zone 'UTC' at time zone 'Asia/Dhaka')::date)"; // kept in UTC
        $row = DB::table('party_roles as r')->join('parties as p', 'p.id', '=', 'r.party_id')->leftJoin('community_people as c', 'c.party_id', '=', 'r.party_id')->where('p.business_id', $id)->where('r.role_key', 'member')->whereRaw('coalesce(c.nameless, false) = false')
            ->selectRaw("count(*) filter (where ({$since} is null or {$since} < ?) and ({$left} is null or {$left} >= ?)) as start, count(*) filter (where {$since} between ? and ?) as joined, count(*) filter (where {$left} between ? and ?) as gone", [$from, $from, $from, $until, $from, $until])->first();

        return ['start' => (int) $row->start, 'joined' => (int) $row->joined, 'left' => (int) $row->gone, 'end' => (int) $row->start + (int) $row->joined - (int) $row->gone];
    }

    /** Terms that ran in these days, up to the last of them. @return list<array{name: string, promised: int, came_year: int, came: int, spent: ?int, left: ?int}> */
    private static function grants(Business $business, string $from, string $until): array
    {
        $year = Gifts::ledger($business, $from, $until)->where('a.is_payment_account', true)->whereNotNull('g.grant_id')->groupBy('g.grant_id')->selectRaw('g.grant_id, sum(l.debit) - sum(l.credit) as paisa')->pluck('paisa', 'grant_id');
        $grants = Grants::query($business)->where('agreed_on', '<=', $until)->where(fn ($q) => $q->where('state', ClubGrant::OPEN)->orWhere('agreed_on', '>=', $from)->orWhere('until_on', '>=', $from)->orWhereIn('club_grants.id', $year->keys()->all()))->orderBy('agreed_on')->orderBy('number')->get();
        $figures = Grants::figures($business, $grants, $until);

        return $grants->map(fn (ClubGrant $g) => ['name' => (string) $g->name, 'promised' => (int) $g->promised_paisa, 'came_year' => (int) ($year[$g->getKey()] ?? 0)] + array_intersect_key($figures[(string) $g->getKey()], ['came' => 1, 'spent' => 1, 'left' => 1]))->values()->all();
    }

    /** Ids of those who gave in these days and did not ask to stay unnamed at the gift; whether they agreed to be named at all is asked when they are shown (YearReports::named). @return list<string> */
    private static function givers(Business $business, string $from, string $until): array
    {
        return Gifts::posted(ClubGift::query()->withoutGlobalScope('business')->where('club_gifts.business_id', $business->getKey())->where('hide_name', false))->join('vouchers as v', 'v.id', '=', 'club_gifts.voucher_id')->whereBetween('v.voucher_date', [$from, $until])
            ->distinct()->orderBy('v.party_id')->pluck('v.party_id')->filter()->map(strval(...))->values()->all();
    }

    private static function lines(string $id): Builder
    {
        return DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $id);
    }

    /** Only the sums, in an order of their own: the database gives the keys of a row back in another. */
    private static function numbers(array $rows): array
    {
        $rows = array_diff_key($rows, ['name' => 1]);
        array_is_list($rows) || ksort($rows);

        return array_map(fn ($v) => is_array($v) ? self::numbers($v) : $v, $rows);
    }
}
