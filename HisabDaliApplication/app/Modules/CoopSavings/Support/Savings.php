<?php

namespace App\Modules\CoopSavings\Support;

use App\Models\Business;
use App\Models\JournalEntry;
use App\Models\Schedule;
use App\Modules\CoopMembers\Support\CoopException;
use App\Modules\CoopMembers\Support\CoopSettings;
use App\Modules\CoopSavings\Models\CoopSavingRow;
use App\Modules\Parties\Models\Party;
use App\Modules\RegularDues\Support\DuePlans;
use App\Support\BanglaInput;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M49.02 What the members of an association saved and what has not come yet;
 * it only reads. What somebody has is always the ledger (2200 by party).
 * What was agreed is a schedule of RegularDues\Support\DuePlans, and the
 * money that came is laid over its days; so nothing owed stands in the books.
 *
 * Two kinds of saving at most: main, and a second one with a name of its own.
 * Added by hand (batch 30).
 */
final class Savings
{
    /** Savings of members, and fines. */
    public const ACCOUNT = '2200';

    public const FINES = '4978';

    public const MAIN = 'main';

    public const SECOND = 'second';

    public const SERIES = [self::MAIN, self::SECOND];

    /** Weekly or monthly; a year is not a rhythm of a society. */
    public const FREQS = ['weekly', 'monthly'];

    /** What the society holds for a member, in paisa. */
    public static function balance(Party $member): int
    {
        return self::balances((string) $member->business_id, [(string) $member->getKey()])[(string) $member->getKey()] ?? 0;
    }

    /** By party, of everybody or of some; who has nothing is not in it. @param list<string>|null $partyIds @return array<string, int> */
    public static function balances(Business|string $business, ?array $partyIds = null, ?string $until = null): array
    {
        return self::ledger($business, self::ACCOUNT)->when($partyIds !== null, fn ($q) => $q->whereIn('l.party_id', $partyIds))->when($until !== null, fn ($q) => $q->where('l.entry_date', '<=', $until))
            ->groupBy('l.party_id')->havingRaw('SUM(l.credit) <> SUM(l.debit)')->selectRaw('l.party_id, SUM(l.credit) - SUM(l.debit) AS n')->pluck('n', 'party_id')->map(fn ($n) => (int) $n)->all();
    }

    /** All that the society holds for its members. */
    public static function total(Business|string $business): int
    {
        return (int) self::ledger($business, self::ACCOUNT)->selectRaw('COALESCE(SUM(l.credit), 0) - COALESCE(SUM(l.debit), 0) AS n')->value('n');
    }

    /** What is left of each kind of saving of a member. @return array<string, int> series => paisa */
    public static function bySeries(Party $member): array
    {
        $rows = CoopSavingRow::query()->withoutGlobalScope('business')->where('party_id', $member->getKey())->standing()->toBase()
            ->groupBy('series')->selectRaw("series, SUM(CASE WHEN way = 'out' THEN -saving_paisa ELSE saving_paisa END) AS n")->pluck('n', 'series');

        return array_map(fn (string $s) => (int) ($rows[$s] ?? 0), array_combine(self::SERIES, self::SERIES));
    }

    /** Of the main saving: asked for, come, not come yet, paid ahead (DuePlans::state). @return array<string, mixed> */
    public static function state(Party $member): array
    {
        return self::states((string) $member->business_id, [(string) $member->getKey()], CoopSettings::today())[(string) $member->getKey()][self::MAIN]
            ?? DuePlans::state(collect(), 0, CoopSettings::today());
    }

    /**
     * The same for many at once, by kind of saving; a kind without an
     * agreement is not in it.
     *
     * @param  list<string>|null  $partyIds
     * @return array<string, array<string, array{due: int, paid: int, owed: int, ahead: int, unpaid: list<array{day: string, amount: int, left: int, opening: bool}>, paid_until: ?string, next: ?array{day: string, left: int}, plans: Collection<int, Schedule>, now: ?Schedule, name: string, fined_until: ?string}>>
     */
    public static function states(Business|string $business, ?array $partyIds, string $day): array
    {
        $id = $business instanceof Business ? (string) $business->getKey() : $business;
        $plans = DuePlans::of($id, DuePlans::SAVING, $partyIds);
        $came = [];

        foreach (CoopSavingRow::query()->withoutGlobalScope('business')->where('business_id', $id)->when($partyIds !== null, fn ($q) => $q->whereIn('party_id', $partyIds))->where('way', CoopSavingRow::IN)->standing()->toBase()
            ->groupBy('party_id', 'series')->selectRaw('party_id, series, SUM(CASE WHEN loose THEN 0 ELSE saving_paisa END) AS n, MAX(fined_until) AS fined')->get() as $row) {
            $came[(string) $row->party_id][(string) $row->series] = [(int) $row->n, $row->fined === null ? null : substr((string) $row->fined, 0, 10)];
        }

        return $plans->groupBy(fn (Schedule $s) => (string) $s->party_id)->map(fn (Collection $of, string $party) => $of->groupBy(fn (Schedule $s) => DuePlans::series($s))
            ->map(function (Collection $own, string $series) use ($came, $party, $day) {
                [$paid, $fined] = $came[$party][$series] ?? [0, null];

                return DuePlans::state($own->values(), $paid, $day) + ['plans' => $own->values(), 'now' => DuePlans::now($own->values(), $day), 'name' => self::name($series, $own->last()), 'fined_until' => $fined];
            })->all())->all();
    }

    /** "সঞ্চয়", or the name the society gave the second kind. */
    public static function name(string $series, ?Schedule $plan = null): string
    {
        return $series === self::MAIN ? (string) __('coop_savings.series.main') : ((string) $plan?->title ?: (string) __('coop_savings.series.second'));
    }

    /** What to ask for on a day: all that has not come, else the next one when it is due within a week. @param array<string, mixed>|null $state */
    public static function ask(?array $state, string $day): int
    {
        if ($state === null) {
            return 0;
        }

        $soon = CarbonImmutable::parse($day)->addDays(6)->toDateString();

        return $state['owed'] > 0 ? $state['owed'] : ($state['next'] !== null && $state['next']['day'] <= $soon ? $state['next']['left'] : 0);
    }

    /**
     * Money in and out for the passbook, oldest first. What was taken back in
     * the same period of the books is left out with its entry.
     *
     * @return Collection<int, object{day: string, words: string, in: int, out: int, voucher_id: ?string}>
     */
    public static function lines(Party $member, string $from, string $until): Collection
    {
        return self::entries($member, self::ACCOUNT, $from, $until);
    }

    /** Fines a member paid, in the same shape (in = paid). @return Collection<int, object{day: string, words: string, in: int, out: int, voucher_id: ?string}> */
    public static function fines(Party $member, string $from, string $until): Collection
    {
        return self::entries($member, self::FINES, $from, $until);
    }

    /** "১২", "১২।" and the like as a number of a member, or null. */
    public static function numberOf(string $words): ?int
    {
        $digits = (string) preg_replace('/\D+/', '', (string) BanglaInput::digits($words));

        return $digits !== '' && strlen($digits) <= 6 && preg_match('/\p{L}/u', $words) !== 1 ? (int) $digits : null;
    }

    /** @return Collection<int, object> */
    private static function entries(Party $member, string $code, string $from, string $until): Collection
    {
        $rows = self::ledger((string) $member->business_id, $code)->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->leftJoin('vouchers as v', 'v.id', '=', 'e.voucher_id')
            ->leftJoin('ledger_entries as r', fn ($j) => $j->on('r.reverses_entry_id', '=', 'e.id')->on('r.entry_date', '=', 'e.entry_date'))
            ->leftJoin('ledger_entries as o', fn ($j) => $j->on('o.id', '=', 'e.reverses_entry_id')->on('o.entry_date', '=', 'e.entry_date'))
            ->whereNull('r.id')->whereNull('o.id')
            ->where('l.party_id', $member->getKey())->whereBetween('l.entry_date', [$from, $until])
            ->orderBy('l.entry_date')->orderBy('e.posted_at')->orderBy('e.id')->orderBy('l.line_no')
            ->get(['l.entry_date', 'l.debit', 'l.credit', 'l.description', 'e.entry_kind', 'e.voucher_id', 'v.voucher_type', 'v.meta', 'v.number']);

        return $rows->map(function (object $r) use ($code) {
            $kind = match (true) {
                $r->entry_kind === JournalEntry::REVERSAL => 'undone',
                $code === self::FINES => 'fine',
                $r->voucher_type === 'coop_saving' && (((array) json_decode((string) $r->meta, true))['old'] ?? false) => 'old',
                $r->voucher_type === 'coop_saving' => 'in',
                $r->voucher_type === 'coop_saving_back' => 'out',
                $r->voucher_type === 'coop_profit_pay' => 'profit', // batch 31 (M49.05)
                default => 'other',
            };

            return (object) ['day' => substr((string) $r->entry_date, 0, 10), 'words' => trim(__('coop_savings.lines.'.$kind).(blank($r->description) || $kind === 'undone' ? '' : ': '.$r->description)), 'in' => (int) $r->credit, 'out' => (int) $r->debit,
                'voucher_id' => $r->voucher_id === null ? null : (string) $r->voucher_id, 'number' => Display::digits((string) $r->number)];
        });
    }

    private static function ledger(Business|string $business, string $code): Builder
    {
        return DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $business instanceof Business ? $business->getKey() : $business)->where('a.code', $code);
    }

    /** @param array<string, string|int> $values */
    public static function no(string $reason, array $values = [], string $field = 'form'): CoopException
    {
        return new CoopException($reason, $values, $field, 'coop_savings');
    }
}
