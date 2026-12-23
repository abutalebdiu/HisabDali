<?php

namespace App\Modules\StaffFunds\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Hr\Models\Employee;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Payroll\Support\Structures;
use App\Modules\StaffFunds\Models\StaffPfMember;
use App\Modules\StaffFunds\Models\StaffPfRow;
use App\Modules\StaffMoney\Support\StaffBook;
use App\Modules\StaffMoney\Support\StaffHold;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M79.10 The only writer of the provident fund: who takes part, and the
 * register with the person's own part and the business's part apart.
 *
 *  - place "books": the business holds the money. Every such row has its
 *    entry on 2175 with the person's party, so the register and the ledger
 *    are one figure: a salary (PayPosting), an opening balance (Dr 3030) or
 *    interest the business gives (Dr 5986), voucher staff_fund_in; money
 *    moved to the fund's own bank (Cr money), voucher staff_fund_out; a
 *    final settlement (M79.11, ProvidentFund::settled).
 *  - place "fund": the money stands in the bank account of the fund itself.
 *    That is no money of the business any more: rows only, no entry.
 *
 * Nobody's part goes under zero at any place. Rows are never changed, only
 * undone together with what wrote them. Added by hand (batch 26).
 */
final class PfBook
{
    // ------------------------------------------------------------------ who takes part

    /** @throws StaffFundException member_already, before_joined, left */
    public static function join(Employee $employee, string $from, string $userId): StaffPfMember
    {
        return DB::transaction(function () use ($employee, $from, $userId) {
            $row = self::hold($employee);
            Structures::notOwn($row, $userId, 'from_on');

            if ($row->isLeft()) {
                throw new StaffFundException('left', ['name' => $row->displayName()], 'from_on');
            }

            if ($from < $row->joined_on->toDateString()) {
                throw new StaffFundException('before_joined', ['day' => Display::date($row->joined_on)], 'from_on');
            }

            $last = StaffPfMember::query()->withoutGlobalScope('business')->where('employee_id', $row->getKey())->orderByDesc('from_on')->first();

            if ($last !== null && ($last->until_on === null || $last->until_on->toDateString() >= $from)) {
                throw new StaffFundException($last->until_on === null ? 'member_already' : 'member_until', ['name' => $row->displayName(), 'day' => Display::date($last->until_on ?? $last->from_on)], 'from_on');
            }

            $member = new StaffPfMember;
            $member->forceFill(['business_id' => $row->business_id, 'employee_id' => $row->getKey(), 'from_on' => $from, 'created_by' => $userId])->save();
            Audit::record('hr.fund.pf_joined', $row, summary: __('staff_funds.audit.pf_joined', ['name' => $row->auditLabel()], 'bn'), meta: ['from' => $from], business: (string) $row->business_id);

            return $member;
        });
    }

    /** The last day of taking part; what is in the fund stays. @throws StaffFundException not_member, before_from */
    public static function stop(Employee $employee, string $until, string $userId): void
    {
        DB::transaction(function () use ($employee, $until, $userId) {
            $row = self::hold($employee);
            Structures::notOwn($row, $userId, 'until_on');
            $member = StaffPfMember::query()->withoutGlobalScope('business')->where('employee_id', $row->getKey())->whereNull('until_on')->lockForUpdate()->first() ?? throw new StaffFundException('not_member', ['name' => $row->displayName()], 'until_on');

            if ($until < $member->from_on->toDateString()) {
                throw new StaffFundException('before_from', ['day' => Display::date($member->from_on)], 'until_on');
            }

            $member->forceFill(['until_on' => $until, 'ended_by' => $userId])->save();
            Audit::record('hr.fund.pf_stopped', $row, summary: __('staff_funds.audit.pf_stopped', ['name' => $row->auditLabel()], 'bn'), meta: ['until' => $until], business: (string) $row->business_id);
        });
    }

    // ------------------------------------------------------------------ reading

    /**
     * What stands for each, own part and the business's part.
     *
     * @param  list<string>|null  $employeeIds
     * @return array<string, array{own: int, business: int}> by employee id
     */
    public static function balances(Business|string $business, string $place, ?array $employeeIds = null, ?string $asOf = null): array
    {
        return StaffPfRow::query()->withoutGlobalScope('business')->standing()->where('business_id', $business instanceof Business ? $business->getKey() : $business)->where('place', $place)
            ->when($employeeIds !== null, fn ($q) => $q->whereIn('employee_id', $employeeIds))->when($asOf, fn ($q) => $q->where('day', '<=', $asOf))
            ->groupBy('employee_id')->selectRaw('employee_id, sum(own_paisa) as own, sum(business_paisa) as business')->toBase()->get()
            ->mapWithKeys(fn ($r) => [(string) $r->employee_id => ['own' => (int) $r->own, 'business' => (int) $r->business]])->all();
    }

    /** @return array{own: int, business: int} */
    public static function balance(Employee $employee, string $place, ?string $asOf = null): array
    {
        return self::balances((string) $employee->business_id, $place, [(string) $employee->getKey()], $asOf)[(string) $employee->getKey()] ?? ['own' => 0, 'business' => 0];
    }

    /**
     * The register: everybody who takes part or has something in the fund.
     *
     * @return array{rows: Collection<int, array<string, mixed>>, sums: array<string, int>, ledger: int}
     */
    public static function register(Business $business): array
    {
        $books = self::balances($business, StaffPfRow::BOOKS);
        $fund = self::balances($business, StaffPfRow::FUND);
        $members = StaffPfMember::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereNull('until_on')->get()->keyBy(fn (StaffPfMember $m) => (string) $m->employee_id);
        $people = Employee::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey(array_values(array_unique([...array_keys($books), ...array_keys($fund), ...$members->keys()->all()])))->with(['party', 'post'])->get();
        $none = ['own' => 0, 'business' => 0];
        $rows = $people->map(function (Employee $e) use ($books, $fund, $members, $none) {
            [$b, $f] = [$books[(string) $e->getKey()] ?? $none, $fund[(string) $e->getKey()] ?? $none];

            return ['employee' => $e, 'member' => $members[(string) $e->getKey()] ?? null, 'own' => $b['own'] + $f['own'], 'business' => $b['business'] + $f['business'], 'held' => $b['own'] + $b['business'], 'fund' => $f['own'] + $f['business']];
        })->filter(fn (array $r) => $r['member'] !== null || $r['own'] !== 0 || $r['business'] !== 0)->sortBy(fn (array $r) => $r['employee']->displayName())->values();

        return ['rows' => $rows, 'sums' => ['own' => $rows->sum('own'), 'business' => $rows->sum('business'), 'held' => $rows->sum('held'), 'fund' => $rows->sum('fund')], 'ledger' => array_sum(self::ledger($business))];
    }

    /** What 2175 says for each party (credit less debit). @return array<string, int> */
    public static function ledger(Business $business, string $account = 'pf', ?array $partyIds = null): array
    {
        return DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $business->getKey())->where('a.code', self::code($account))->when($partyIds !== null, fn ($q) => $q->whereIn('l.party_id', $partyIds))
            ->groupBy('l.party_id')->selectRaw('l.party_id, sum(l.credit) - sum(l.debit) as n')->get()->mapWithKeys(fn ($r) => [(string) $r->party_id => (int) $r->n])->filter()->all();
    }

    /** One employee's lines, oldest first, with what stands after each at both places together. @return array{rows: list<array<string, mixed>>, own: int, business: int} */
    public static function statement(Employee $employee): array
    {
        $own = $business = 0;
        $rows = [];

        foreach (StaffPfRow::query()->withoutGlobalScope('business')->standing()->where('employee_id', $employee->getKey())->with(['run.bonus', 'voucher'])->orderBy('day')->orderBy('created_at')->orderBy('id')->get()->groupBy(fn (StaffPfRow $r) => $r->kind.'|'.$r->batch.'|'.$r->day->toDateString()) as $together) {
            /** @var StaffPfRow $first */
            $first = $together->first();
            // Money that moved from the business to the fund's bank is one line that changes nothing for the person.
            [$o, $b] = [(int) $together->sum('own_paisa'), (int) $together->sum('business_paisa')];
            $own += $o;
            $business += $b;
            $rows[] = ['row' => $first, 'own' => $o, 'business' => $b, 'moved' => $first->kind === 'moved' ? -(int) $together->where('place', StaffPfRow::BOOKS)->sum(fn (StaffPfRow $r) => $r->own_paisa + $r->business_paisa) : 0, 'after' => $own + $business];
        }

        return ['rows' => $rows, 'own' => $own, 'business' => $business];
    }

    public static function hasRun(string $runId): bool
    {
        return StaffPfRow::query()->withoutGlobalScope('business')->where('pay_run_id', $runId)->exists();
    }

    // ------------------------------------------------------------------ money

    /**
     * What was in the fund before this software: held by the business (an
     * entry against 3030) or standing in the fund's own bank (no entry).
     *
     * @throws StaffFundException|\App\Modules\Vouchers\Support\VoucherException|\App\Modules\Ledger\Support\PostingException amount
     */
    public static function opening(Employee $employee, int $own, int $theirs, string $place, string $day, string $key, string $userId): void
    {
        self::once($key, function () use ($employee, $own, $theirs, $place, $day, $key, $userId) {
            $row = self::hold($employee);
            Structures::notOwn($row, $userId, 'own');

            if ($own + $theirs <= 0) {
                throw new StaffFundException('amount', [], 'own');
            }

            $business = $row->business;
            $voucher = $place === StaffPfRow::BOOKS ? self::fundIn($business, 'opening', $day, [(string) $row->party_id => $own + $theirs], __('staff_funds.memo.opening', [], 'bn'), $userId) : null;
            self::write($business, (string) $row->getKey(), (string) $row->party_id, ['place' => $place, 'kind' => 'opening', 'day' => $day, 'own_paisa' => $own, 'business_paisa' => $theirs, 'voucher_id' => $voucher?->getKey(), 'batch' => $key], $userId);
            Audit::record('hr.fund.pf_opening', $row, summary: __('staff_funds.audit.pf_opening', ['name' => $row->auditLabel()], 'bn'), meta: ['place' => $place], business: $business);
        });
    }

    /**
     * Interest or profit for all members, shared by what each has at that
     * place on that day, own part and the business's part alike; the sum of
     * the shares is the typed sum to the paisa. "books": the business gives
     * it (a cost); "fund": the fund's own bank earned it (no entry).
     *
     * @throws StaffFundException|\App\Modules\Vouchers\Support\VoucherException|\App\Modules\Ledger\Support\PostingException nothing_there
     */
    public static function interest(Business $business, string $place, int $sum, string $day, ?string $note, string $key, string $userId): int
    {
        $n = 0;
        self::once($key, function () use ($business, $place, $sum, $day, $note, $key, $userId, &$n) {
            $people = self::holdAll($business, $place);
            $have = array_filter(self::balances($business, $place, array_keys($people->all()), $day), fn (array $b) => $b['own'] + $b['business'] > 0);

            if ($have === []) {
                throw new StaffFundException('nothing_there', [], 'amount');
            }

            $parts = self::share($sum, $have);

            foreach (array_chunk($parts, (int) FundSettings::get('voucher_people'), true) as $some) {
                $some = array_filter($some, fn (array $p) => $p['own'] + $p['business'] > 0);

                if ($some === []) {
                    continue;
                }

                $voucher = $place === StaffPfRow::BOOKS ? self::fundIn($business, 'interest', $day, collect($some)->mapWithKeys(fn (array $p, string $id) => [(string) $people[$id]->party_id => $p['own'] + $p['business']])->all(), $note, $userId) : null;

                foreach ($some as $id => $part) {
                    self::write($business, (string) $id, (string) $people[$id]->party_id, ['place' => $place, 'kind' => 'interest', 'day' => $day, 'own_paisa' => $part['own'], 'business_paisa' => $part['business'], 'voucher_id' => $voucher?->getKey(), 'batch' => $key, 'note' => $note], $userId);
                    $n++;
                }
            }

            Audit::record('hr.fund.pf_interest', $business, summary: __('staff_funds.audit.pf_interest', ['count' => Display::number($n)], 'bn'), meta: ['place' => $place, 'people' => $n], business: $business);
        });

        return $n;
    }

    /**
     * Everything the business holds for its members up to a day goes to the
     * bank account of the fund: Dr 2175 / Cr money.
     *
     * @throws StaffFundException|\App\Modules\Vouchers\Support\VoucherException|\App\Modules\Ledger\Support\PostingException account, nothing_there
     */
    public static function moveOut(Business $business, string $accountId, string $day, ?string $note, string $key, string $userId): int
    {
        if (! StaffBook::isMoneyAccount((string) $business->getKey(), $accountId)) {
            throw new StaffFundException('account', [], 'account_id');
        }

        $moved = 0;
        self::once($key, function () use ($business, $accountId, $day, $note, $key, $userId, &$moved) {
            $people = self::holdAll($business, StaffPfRow::BOOKS);
            $have = self::movable($business, $day);

            if ($have === []) {
                throw new StaffFundException('nothing_there', [], 'day');
            }

            $fund = SystemAccounts::ensure($business, self::code('pf'));

            foreach (array_chunk($have, (int) FundSettings::get('voucher_people'), true) as $some) {
                $lines = [];
                $sum = 0;

                foreach ($some as $id => $b) {
                    $lines[] = ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $fund->getKey(), 'party_id' => (string) $people[$id]->party_id, 'amount_paisa' => $b['own'] + $b['business']];
                    $sum += $b['own'] + $b['business'];
                }

                $voucher = Vouchers::create($business, 'staff_fund_out', ['voucher_date' => $day, 'notes' => $note], [...$lines, ['line_kind' => VoucherLine::PAYMENT, 'account_id' => $accountId, 'amount_paisa' => $sum]], $userId);
                $moved += $sum;

                foreach ($some as $id => $b) {
                    foreach ([StaffPfRow::BOOKS => -1, StaffPfRow::FUND => 1] as $place => $sign) {
                        self::write($business, (string) $id, (string) $people[$id]->party_id, ['place' => $place, 'kind' => 'moved', 'day' => $day, 'own_paisa' => $sign * $b['own'], 'business_paisa' => $sign * $b['business'], 'voucher_id' => $voucher->getKey(), 'batch' => $key, 'note' => $note], $userId);
                    }
                }
            }
        });

        return $moved;
    }

    /** What can go to the fund's bank as of a day: never more than is there now. @return array<string, array{own: int, business: int}> */
    public static function movable(Business $business, string $day): array
    {
        $now = self::balances($business, StaffPfRow::BOOKS);
        $then = self::balances($business, StaffPfRow::BOOKS, null, $day);
        $out = [];

        foreach ($then as $id => $b) {
            $own = max(0, min($b['own'], $now[$id]['own'] ?? 0));
            $theirs = max(0, min($b['business'], $now[$id]['business'] ?? 0));
            $own + $theirs > 0 && $out[$id] = ['own' => $own, 'business' => $theirs];
        }

        return $out;
    }

    /** The fund itself paid a member out of its bank: only the register, the business paid nothing. @throws StaffFundException amount, more_than_there */
    public static function paidByFund(Employee $employee, int $own, int $theirs, string $day, ?string $note, string $key, string $userId): void
    {
        self::once($key, function () use ($employee, $own, $theirs, $day, $note, $key, $userId) {
            $row = self::hold($employee);
            Structures::notOwn($row, $userId, 'own');
            $have = self::balance($row, StaffPfRow::FUND);

            if ($own + $theirs <= 0) {
                throw new StaffFundException('amount', [], 'own');
            }

            foreach (['own' => $own, 'business' => $theirs] as $part => $want) {
                if ($want > $have[$part]) {
                    throw new StaffFundException('more_than_there', ['left' => Money::show(max(0, $have[$part]))], $part);
                }
            }

            self::write($row->business, (string) $row->getKey(), (string) $row->party_id, ['place' => StaffPfRow::FUND, 'kind' => 'paid', 'day' => $day, 'own_paisa' => -$own, 'business_paisa' => -$theirs, 'batch' => $key, 'note' => $note], $userId);
            Audit::record('hr.fund.pf_paid', $row, summary: __('staff_funds.audit.pf_paid', ['name' => $row->auditLabel()], 'bn'), business: (string) $row->business_id);
        });
    }

    // ------------------------------------------------------------------ taking back

    /** Rows without an entry in the books (place "fund"). @throws StaffFundException gone, more_than_there */
    public static function undoBatch(Business $business, string $batch, string $reason, string $userId): void
    {
        DB::transaction(function () use ($business, $batch, $reason) {
            $query = fn () => StaffPfRow::query()->withoutGlobalScope('business')->standing()->where('business_id', $business->getKey())->where('batch', $batch)->where('place', StaffPfRow::FUND)->whereNull('voucher_id')->whereNull('source_id');
            $ids = $query()->pluck('employee_id')->map(fn ($id) => (string) $id)->unique()->values()->all();
            $ids === [] && throw new StaffFundException('gone');
            StaffHold::people($business, $ids);
            $query()->update(['undone_at' => now()]);

            if (self::short($business, $ids) !== []) {
                throw new StaffFundException('fund_moved', ['names' => implode(', ', self::short($business, $ids))]);
            }

            Audit::record('hr.fund.pf_undone', $business, summary: __('staff_funds.audit.pf_undone', [], 'bn'), meta: ['reason' => $reason, 'people' => count($ids)], business: $business);
        });
    }

    /** The voucher of some rows was reversed (StaffFundKeeper, same transaction). @return list<string> names of those who would stand under zero */
    public static function undoVoucher(Voucher $voucher): array
    {
        $rows = StaffPfRow::query()->withoutGlobalScope('business')->standing()->where('voucher_id', $voucher->getKey());
        $ids = (clone $rows)->pluck('employee_id')->map(fn ($id) => (string) $id)->unique()->values()->all();

        if ($ids === []) {
            return [];
        }

        StaffHold::people((string) $voucher->business_id, $ids);
        $rows->update(['undone_at' => now()]);

        return self::short((string) $voucher->business_id, $ids);
    }

    /** A salary sheet is taken back (SalaryKept, people held by PayRuns). @return list<string> names of those who would stand under zero */
    public static function undoRun(Business $business, string $runId): array
    {
        $rows = StaffPfRow::query()->withoutGlobalScope('business')->standing()->where('pay_run_id', $runId);
        $ids = (clone $rows)->pluck('employee_id')->map(fn ($id) => (string) $id)->unique()->values()->all();
        $rows->update(['undone_at' => now()]);

        return $ids === [] ? [] : self::short($business, $ids);
    }

    /** @param array<string, mixed> $data place (books when left out), kind, day, own_paisa, business_paisa, batch … */
    public static function write(Business $business, string $employeeId, string $partyId, array $data, string $userId): StaffPfRow
    {
        $row = new StaffPfRow;
        $row->forceFill($data + ['business_id' => $business->getKey(), 'employee_id' => $employeeId, 'party_id' => $partyId, 'place' => StaffPfRow::BOOKS, 'created_by' => $userId])->save();

        return $row;
    }

    // ------------------------------------------------------------------ steps

    /** The same form sent twice does the thing once: its key is the batch of the rows. */
    private static function once(string $key, \Closure $do): void
    {
        DB::transaction(function () use ($key, $do) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['staff_pf.form.'.$key]);
            StaffPfRow::query()->withoutGlobalScope('business')->where('batch', $key)->exists() || $do();
        });
    }

    private static function hold(Employee $employee): Employee
    {
        return StaffHold::people((string) $employee->business_id, [(string) $employee->getKey()])->first() ?? throw new StaffFundException('gone');
    }

    /** Everybody with a row at a place, held. @return Collection<string, Employee> */
    private static function holdAll(Business $business, string $place): Collection
    {
        return StaffHold::people($business, StaffPfRow::query()->withoutGlobalScope('business')->standing()->where('business_id', $business->getKey())->where('place', $place)->distinct()->pluck('employee_id')->map(fn ($id) => (string) $id)->all());
    }

    /** Dr 3030 or 5986 / Cr 2175 for each party. @param array<string, int> $amounts party id => paisa */
    private static function fundIn(Business $business, string $why, string $day, array $amounts, ?string $note, string $userId): Voucher
    {
        $fund = SystemAccounts::ensure($business, self::code('pf'));

        return Vouchers::create($business, 'staff_fund_in', ['voucher_date' => $day, 'notes' => $note, 'meta' => ['why' => $why]],
            array_map(fn (string $party, int $paisa) => ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $fund->getKey(), 'party_id' => $party, 'amount_paisa' => $paisa], array_map(strval(...), array_keys($amounts)), array_values($amounts)), $userId);
    }

    /**
     * Share a sum by what each has; what rounding leaves goes to the largest remainders.
     *
     * @param  array<string, array{own: int, business: int}>  $have
     * @return array<string, array{own: int, business: int}>
     */
    public static function share(int $sum, array $have): array
    {
        $all = array_sum(array_map(fn (array $b) => $b['own'] + $b['business'], $have));
        $out = $rests = [];
        $left = $sum;

        foreach ($have as $id => $b) {
            foreach (['own', 'business'] as $part) {
                $out[$id][$part] = intdiv($sum * $b[$part], $all);
                $rests[$id.'|'.$part] = $sum * $b[$part] % $all;
                $left -= $out[$id][$part];
            }
        }

        arsort($rests);

        foreach (array_slice(array_keys($rests), 0, $left) as $at) {
            [$id, $part] = explode('|', $at);
            $out[$id][$part]++;
        }

        return $out;
    }

    /** @param list<string> $ids @return list<string> names of those with less than nothing at some place */
    private static function short(Business|string $business, array $ids): array
    {
        $bad = [];

        foreach ([StaffPfRow::BOOKS, StaffPfRow::FUND] as $place) {
            foreach (self::balances($business, $place, $ids) as $id => $b) {
                ($b['own'] < 0 || $b['business'] < 0) && $bad[$id] = true;
            }
        }

        return $bad === [] ? [] : Employee::query()->withoutGlobalScope('business')->whereKey(array_keys($bad))->with('party')->get()->map(fn (Employee $e) => $e->displayName())->sort()->values()->all();
    }

    public static function code(string $account): string
    {
        return (string) FundSettings::get('accounts')[$account];
    }

    /** 750 to "7.5" in the digits of the page. */
    public static function percent(int $bp): string
    {
        return Display::number(rtrim(rtrim(Money::toTaka($bp), '0'), '.'));
    }
}
