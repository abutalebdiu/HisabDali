<?php

namespace App\Modules\DailyDeposits\Support;

use App\Models\Business;
use App\Models\Schedule;
use App\Modules\DailyDeposits\Models\DailyDay;
use App\Modules\DailyDeposits\Models\DailyDeposit;
use App\Modules\DailyDeposits\Models\DailyLetOff;
use App\Modules\Ledger\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M38.02 Reading for the pages: the list of a day with its sums, and the
 * month of one driver. Writes nothing. Money in paisa. Added by hand
 * (batch 21).
 */
final class DayList
{
    /**
     * Every vehicle and shift of a day.
     *
     * @return list<array{row: DailyDay, person: string, label: string, due: int, paid: int, let: int, left: int, written_off: int, before: int, now: int, fill: int, all: int, warnings: list<string>}>
     *                                                                                                                                                                                                   fill = what is missing today, all = with the old money
     */
    public static function rows(Business $business, string $day): array
    {
        $id = (string) $business->getKey();
        $rows = DailyDay::query()->withoutGlobalScope('business')->where('business_id', $id)->where('day', $day)->where('state', '!=', DailyDay::DROPPED)
            ->with(['asset', 'party', 'dueVoucher', 'deposits.voucher', 'deposits.account', 'deposits.creator:id,name', 'letOffs.voucher', 'letOffs.creator:id,name', 'changer:id,name'])->get();

        if ($rows->isEmpty()) {
            return [];
        }

        $people = $rows->pluck('party_id')->map(fn ($p) => (string) $p)->unique()->values()->all();
        $before = DriverMoney::before($id, $people, $day);
        $now = DriverMoney::dues($id, $people);
        $gone = LetOffs::writtenOff($id, $people);
        // Licence and fitness matter on the day itself, not on a page of last week.
        $warnings = $day === DailySettings::today() ? Roster::warnings($business, $day) : [];
        $out = [];

        foreach ($rows as $row) {
            $party = (string) $row->party_id;
            [$due, $paid, $let] = [$row->due(), $row->paid(), $row->letOff()];
            $left = max(0, $due - $paid - $let);
            $fill = $row->mode === DailyDay::VARIABLE ? 0 : min($left, max(0, $now[$party]));

            $out[] = ['row' => $row, 'person' => $party, 'label' => Roster::label($row->asset), 'due' => $due, 'paid' => $paid, 'let' => $let, 'left' => $left, 'written_off' => $gone[$party] ?? 0, 'before' => $before[$party], 'now' => $now[$party], 'fill' => $fill,
                'all' => $row->mode !== DailyDay::VARIABLE && $now[$party] > $fill ? $now[$party] : 0,
                'warnings' => $warnings[(string) $row->duty_id] ?? []];
        }

        $order = ['day' => 0, 'full' => 1, 'night' => 2];
        usort($out, fn ($a, $b) => [$a['label'], $order[$a['row']->shift] ?? 3] <=> [$b['label'], $order[$b['row']->shift] ?? 3]);

        return $out;
    }

    /**
     * What came in on a day: in all, by account, by who wrote it, and the
     * rows for no vehicle (old money on the driver's page).
     *
     * @return array{total: int, accounts: list<array{name: string, amount: int, count: int}>, people: list<array{name: string, amount: int, count: int}>, other: Collection<int, DailyDeposit>, lets: Collection<int, DailyLetOff>} lets = let off or given up on that day for another day or old arrears
     */
    public static function sums(string $businessId, string $day): array
    {
        $rows = DailyDeposit::query()->withoutGlobalScope('business')->where('business_id', $businessId)->where('day', $day)->live()->with(['account', 'creator:id,name', 'party', 'voucher'])->orderBy('created_at')->get();
        $by = fn (string $key, callable $name) => $rows->groupBy($key)->map(fn (Collection $g) => ['name' => (string) $name($g->first()), 'amount' => (int) $g->sum('amount_paisa'), 'count' => $g->count()])->sortByDesc('amount')->values()->all();

        return ['total' => (int) $rows->sum('amount_paisa'), 'accounts' => $by('account_id', fn (DailyDeposit $d) => $d->account?->label()), 'people' => $by('created_by', fn (DailyDeposit $d) => $d->creator?->name ?? '—'),
            'other' => $rows->whereNull('daily_deposit_day_id')->values(),
            'lets' => DailyLetOff::query()->withoutGlobalScope('business')->where('business_id', $businessId)->where('day', $day)->whereDoesntHave('dailyDay', fn ($q) => $q->where('day', $day))->with(['voucher', 'party', 'dailyDay', 'creator:id,name'])->orderBy('created_at')->get()];
    }

    /**
     * One driver, one month: a line for each day on which something was due
     * or came in, and what was owed when that day was over. Other entries
     * of the same person on 1100 (an opening balance, a sale) are in the
     * balance too, so it is the one the books have.
     *
     * @return array{start: int, end: int, due: int, in: int, let: int, days: list<array{day: string, rows: Collection<int, DailyDay>, other: Collection<int, DailyDeposit>, lets: Collection<int, DailyLetOff>, due: int, in: int, let: int, else: int, balance: int}>}
     */
    public static function month(Business $business, string $partyId, string $month): array
    {
        $id = (string) $business->getKey();
        $from = $month.'-01';
        $to = CarbonImmutable::parse($from)->endOfMonth()->toDateString();
        $rows = DailyDay::query()->withoutGlobalScope('business')->where('business_id', $id)->where('party_id', $partyId)->whereBetween('day', [$from, $to])->where('state', '!=', DailyDay::DROPPED)
            ->with(['asset', 'dueVoucher', 'deposits.voucher', 'deposits.account', 'deposits.creator:id,name', 'changer:id,name'])->orderBy('day')->get()->groupBy(fn (DailyDay $r) => $r->day->toDateString());
        $loose = DailyDeposit::query()->withoutGlobalScope('business')->where('business_id', $id)->where('party_id', $partyId)->whereNull('daily_deposit_day_id')->whereBetween('day', [$from, $to])
            ->with(['voucher', 'account', 'creator:id,name'])->orderBy('created_at')->get()->groupBy(fn (DailyDeposit $d) => $d->day->toDateString());
        $lets = DailyLetOff::query()->withoutGlobalScope('business')->where('business_id', $id)->where('party_id', $partyId)->whereBetween('day', [$from, $to])
            ->with(['voucher', 'dailyDay', 'creator:id,name'])->orderBy('created_at')->get()->groupBy(fn (DailyLetOff $l) => $l->day->toDateString());
        $nets = DB::table('ledger_lines')->join('accounts', 'accounts.id', '=', 'ledger_lines.account_id')->where('ledger_lines.business_id', $id)->where('ledger_lines.party_id', $partyId)
            ->where('accounts.code', DailySettings::DUE_ACCOUNT)->whereBetween('ledger_lines.entry_date', [$from, $to])->groupBy('ledger_lines.entry_date')
            ->selectRaw('ledger_lines.entry_date AS day, SUM(ledger_lines.debit) - SUM(ledger_lines.credit) AS net')->pluck('net', 'day')->mapWithKeys(fn ($v, $d) => [substr((string) $d, 0, 10) => (int) $v]);
        $start = $balance = DriverMoney::before($id, [$partyId], $from)[$partyId];
        $out = ['start' => $start, 'end' => $start, 'due' => 0, 'in' => 0, 'let' => 0, 'days' => []];

        foreach ($rows->keys()->merge($loose->keys())->merge($lets->keys())->merge($nets->filter()->keys())->unique()->sort() as $day) {
            $of = $rows->get($day, collect());
            $other = $loose->get($day, collect());
            $due = (int) $of->sum(fn (DailyDay $r) => $r->due());
            $in = (int) $of->sum(fn (DailyDay $r) => $r->paid()) + (int) $other->filter(fn (DailyDeposit $d) => $d->counts())->sum('amount_paisa');
            $income = (int) $of->sum(fn (DailyDay $r) => $r->deposits->filter(fn (DailyDeposit $d) => $d->counts() && $d->kind === DailyDeposit::INCOME)->sum('amount_paisa'));
            $let = (int) $lets->get($day, collect())->filter(fn (DailyLetOff $l) => $l->counts())->sum('amount_paisa');
            $balance += $nets->get($day, 0);
            $out['due'] += $due;
            $out['in'] += $in;
            $out['let'] += $let;
            $out['days'][] = ['day' => $day, 'rows' => $of, 'other' => $other, 'lets' => $lets->get($day, collect()), 'due' => $due, 'in' => $in, 'let' => $let, 'else' => $nets->get($day, 0) - $due + $in - $income + $let, 'balance' => $balance];
        }

        $out['end'] = $balance;
        $out['days'] = array_reverse($out['days']);

        return $out;
    }

    /** "৳700 a day", "what he brings", for a row or a target. */
    public static function targetText(string $mode, ?int $amount): string
    {
        return match ($mode) {
            DailyDay::FIXED => Money::show((int) $amount),
            DailyDay::VARIABLE => __('daily_deposits.modes.variable').($amount ? ' ('.__('daily_targets.about', ['amount' => Money::show($amount)]).')' : ''),
            default => __('daily_deposits.modes.'.$mode),
        };
    }

    /** The targets page: every driver with a duty or a target. @return array{missing: list<array<string, mixed>>, rows: list<array<string, mixed>>} */
    public static function targets(Business $business): array
    {
        $id = (string) $business->getKey();
        $today = DailySettings::today();
        $targets = Targets::going($id, $today)->loadMissing(['asset' => fn ($q) => $q->withoutGlobalScope('business'), 'party' => fn ($q) => $q->withoutGlobalScope('business')])->groupBy(fn (Schedule $t) => Targets::keyOf($t));
        $missing = [];
        $rows = [];
        $seen = [];

        foreach (Roster::current($id, $today) as $duty) {
            $key = Targets::key((string) $duty->asset_id, (string) $duty->driver->party_id, (string) $duty->shift);

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = $duty;

            if (! $targets->has($key)) {
                $missing[] = ['duty' => $duty, 'label' => Roster::label($duty->vehicle), 'kind' => Roster::kind($duty->vehicle), 'name' => (string) $duty->driver->party->name];
            }
        }

        // The amount the vehicle had with its last driver, as a proposal.
        if ($missing !== []) {
            $last = Targets::query($id)->whereIn('asset_id', array_map(fn ($m) => $m['duty']->asset_id, $missing))->orderBy('starts_on')->get()->keyBy(fn (Schedule $t) => $t->asset_id.'|'.Targets::shift($t));
            $missing = array_map(fn ($m) => $m + ['last' => $last->get($m['duty']->asset_id.'|'.$m['duty']->shift)], $missing);
        }

        foreach ($targets as $key => $list) {
            $now = $list->first(fn (Schedule $t) => $t->starts_on->toDateString() <= $today);
            $main = $now ?? $list->first();
            $rows[] = ['target' => $main, 'now' => $now, 'next' => $list->first(fn (Schedule $t) => $t->starts_on->toDateString() > $today), 'label' => Roster::label($main->asset), 'kind' => Roster::kind($main->asset),
                'name' => (string) $main->party?->name, 'shift' => Targets::shift($main), 'idle' => ! isset($seen[$key])];
        }

        usort($missing, fn ($a, $b) => [$a['label'], $a['name']] <=> [$b['label'], $b['name']]);
        usort($rows, fn ($a, $b) => [$a['label'], $a['shift'], $a['name']] <=> [$b['label'], $b['shift'], $b['name']]);

        return ['missing' => $missing, 'rows' => $rows];
    }
}
