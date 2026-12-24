<?php

namespace App\Modules\StaffMoney\Support;

use App\Models\Business;
use App\Modules\Funds\Support\Funds;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Support\Employees;
use App\Modules\Hr\Support\MonthClose;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\Posting;
use App\Modules\StaffMoney\Models\StaffAdvance;
use App\Modules\StaffMoney\Models\StaffAdvanceChange;
use App\Modules\StaffMoney\Models\StaffAdvanceEntry;
use App\Support\Audit\Audit;
use App\Support\Display;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M79.06 The only writer of staff_advances, their entries and changes.
 *
 *     given             Dr 1110 Advance to staff (party) / Cr cash, bank or wallet
 *     back in money     Dr cash, bank or wallet          / Cr 1110 (party)
 *     back by salary    posted by payroll (Dr 5140 … / Cr 1110); recovered() only writes it down here
 *
 * What is left of an advance is its amount less the live entries. What is
 * left of all of a person's advances is the balance of 1110, but for what
 * stood there before (opening balance, imports): loose() says how much that
 * is, and adopt() gives it a plan without posting it again. The farm (M07)
 * keeps no advances of its own, so nothing is counted twice.
 *
 * Payroll asks due() for the instalments of a month, and calls recovered()
 * and unrecovered() inside its own transaction. No interest. Added by hand
 * (batch 19).
 */
final class Advances
{
    /**
     * The instalments of a month, oldest advance first. A month put off has
     * none; what another salary sheet of the month took already counts.
     *
     * @param  list<string>  $employeeIds
     * @return array<string, list<array{advance_id: string, label: string, amount_paisa: int, left_paisa: int}>>
     */
    public static function due(Business $business, array $employeeIds, string $month): array
    {
        $out = array_fill_keys($employeeIds, []);
        $rows = StaffAdvance::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('employee_id', $employeeIds)->where('state', StaffAdvance::GIVEN)->where('first_month', '<=', $month)
            ->whereDoesntHave('planChanges', fn ($q) => $q->where('kind', StaffAdvanceChange::PUT_OFF)->where('month', $month))->orderBy('given_on')->orderBy('number')->get();
        $left = self::left($rows);
        $taken = StaffAdvanceEntry::query()->withoutGlobalScope('business')->whereIn('staff_advance_id', $rows->modelKeys())->where('live', true)->where('kind', StaffAdvanceEntry::SALARY)->where('month', $month)
            ->groupBy('staff_advance_id')->selectRaw('staff_advance_id, sum(amount_paisa) as n')->pluck('n', 'staff_advance_id');

        foreach ($rows as $row) {
            $id = (string) $row->getKey();
            $amount = min($row->instalment_paisa - (int) ($taken[$id] ?? 0), $left[$id]);

            if ($amount > 0) {
                $out[(string) $row->employee_id][] = ['advance_id' => $id, 'label' => (string) __('staff_advances.label', ['number' => Display::digits($row->number)]), 'amount_paisa' => $amount, 'left_paisa' => $left[$id]];
            }
        }

        return $out;
    }

    /**
     * A salary sheet is approved: what it took of each advance is written
     * down. Inside payroll's transaction, after its entry is posted.
     *
     * @param  array<string, list<array{advance_id: string, amount_paisa: int}>>  $taken  employee id => …
     *
     * $end (batch 26, M79.11): the job is over and all that is out comes back, whatever month was put off.
     *
     * @throws StaffMoneyException advance_gone, more_than_left, put_off_since: the draft is older than the advance; work it out again
     */
    public static function recovered(Business $business, string $runId, string $month, array $taken, bool $end = false): void
    {
        $taken = array_filter($taken);
        StaffHold::people($business, array_keys($taken));
        $rows = StaffAdvance::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey(array_column(array_merge(...array_values($taken)), 'advance_id'))->orderBy('id')->lockForUpdate()->get()->keyBy(fn ($r) => (string) $r->getKey());
        $left = self::left($rows);
        $off = StaffAdvanceChange::query()->withoutGlobalScope('business')->whereIn('staff_advance_id', $rows->modelKeys())->where('kind', StaffAdvanceChange::PUT_OFF)->where('month', $month)->pluck('staff_advance_id')->all();

        foreach ($taken as $employeeId => $list) {
            foreach ($list as ['advance_id' => $id, 'amount_paisa' => $paisa]) {
                $row = $rows[$id] ?? null;

                if ($paisa === 0) {
                    continue;
                }

                if ($row === null || ! $row->isGiven() || (string) $row->employee_id !== (string) $employeeId) {
                    throw new StaffMoneyException('advance_gone', ['number' => Display::digits((string) $row?->number)], 'advance');
                }

                if (! $end && in_array($id, $off, true)) {
                    throw new StaffMoneyException('put_off_since', ['number' => Display::digits($row->number), 'month' => MonthClose::label($month)], 'advance');
                }

                if ($paisa < 0 || $paisa > $left[$id]) {
                    throw new StaffMoneyException('more_than_left', ['number' => Display::digits($row->number), 'left' => Money::show($left[$id])], 'advance');
                }

                $left[$id] -= $paisa;
                (new StaffAdvanceEntry)->forceFill(['business_id' => $row->business_id, 'staff_advance_id' => $id, 'employee_id' => $employeeId, 'kind' => StaffAdvanceEntry::SALARY, 'amount_paisa' => $paisa, 'month' => $month, 'run_id' => $runId, 'day' => Employees::today(), 'created_by' => auth()->id()])->save();
            }
        }
    }

    /** The salary sheet is undone: its instalments are open again. Inside payroll's transaction. */
    public static function unrecovered(Business $business, string $runId): void
    {
        $rows = StaffAdvanceEntry::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('run_id', $runId)->where('live', true)->get();
        StaffHold::people($business, $rows->pluck('employee_id')->unique()->values()->all());
        StaffAdvanceEntry::query()->withoutGlobalScope('business')->whereKey($rows->modelKeys())->where('live', true)->update(['live' => false, 'undone_by' => auth()->id(), 'undone_at' => now(), 'updated_at' => now()]);
    }

    /**
     * What is left of each given advance: id => paisa.
     *
     * @param  iterable<int|string, StaffAdvance>  $advances
     * @return array<string, int>
     */
    public static function left(iterable $advances): array
    {
        $rows = collect($advances)->keyBy(fn (StaffAdvance $a) => (string) $a->getKey());
        $back = StaffAdvanceEntry::query()->withoutGlobalScope('business')->whereIn('staff_advance_id', $rows->keys()->all())->where('live', true)->groupBy('staff_advance_id')->selectRaw('staff_advance_id, sum(amount_paisa) as n')->pluck('n', 'staff_advance_id');

        return $rows->map(fn (StaffAdvance $a, $id) => $a->isGiven() ? $a->amount_paisa - (int) ($back[$id] ?? 0) : 0)->all();
    }

    /** Left of all advances of one employee. */
    public static function leftOf(Employee $employee): int
    {
        return array_sum(self::left(self::given($employee)));
    }

    /** On 1110 for this employee without an advance here: opening balance, an import, a voucher. Negative when the books have less. */
    public static function loose(Employee $employee): int
    {
        return StaffBook::outOf($employee) - self::leftOf($employee);
    }

    /** @return Collection<int, StaffAdvance> */
    public static function given(Employee $employee): Collection
    {
        return StaffAdvance::query()->withoutGlobalScope('business')->where('employee_id', $employee->getKey())->where('state', StaffAdvance::GIVEN)->orderBy('given_on')->orderBy('number')->get();
    }

    /**
     * An employee asks for one with his own login; nothing is paid yet.
     *
     * @param  array{amount: int, months: int, first_month: string, reason: ?string}  $data
     *
     * @throws StaffMoneyException self_off, too_many_waiting, over_limit
     */
    public static function ask(Employee $employee, array $data, string $userId): StaffAdvance
    {
        $settings = StaffMoneySettings::of($employee->business);

        if (! $settings['self_ask']) {
            throw new StaffMoneyException('self_off');
        }

        return DB::transaction(function () use ($employee, $data, $userId) {
            $employee = self::hold($employee);

            if (StaffAdvance::query()->withoutGlobalScope('business')->where('employee_id', $employee->getKey())->where('state', StaffAdvance::ASKED)->count() >= (int) StaffMoneySettings::get('waiting_max')) {
                throw new StaffMoneyException('too_many_waiting');
            }

            self::mustFit($employee, $data['amount']);
            $row = self::make($employee, $data['amount'], self::instalment($data['amount'], $data['months']), $data['first_month'], $data['reason'], $userId);
            $row->forceFill(['state' => StaffAdvance::ASKED, 'by_self' => true])->save();
            self::audit($row, 'asked');
            DB::afterCommit(fn () => StaffMoneyNotices::asked($row));

            return $row;
        });
    }

    /**
     * The office gives one: the money goes out of the account now.
     *
     * @param  array{amount: int, instalment: int, first_month: string, reason: ?string, day: string, account_id: string, key: string}  $data
     *
     * @throws StaffMoneyException|\App\Modules\Ledger\Support\PostingException account, over_limit, first_month
     */
    public static function give(Employee $employee, array $data, string $userId): StaffAdvance
    {
        return DB::transaction(function () use ($employee, $data, $userId) {
            $employee = self::hold($employee);
            $have = StaffAdvance::query()->withoutGlobalScope('business')->where('business_id', $employee->business_id)->where('form_key', $data['key'])->first();

            // The same press again.
            if ($have !== null) {
                return $have;
            }

            self::notOwn($employee, $userId);
            self::mustFit($employee, $data['amount']);
            $row = self::make($employee, $data['amount'], $data['instalment'], $data['first_month'], $data['reason'], $userId);
            $row->forceFill(['form_key' => $data['key']]);

            return self::pay($row, $data['day'], $data['account_id'], $userId, null);
        });
    }

    /**
     * One that was asked for is given, perhaps with another amount or plan.
     *
     * @param  array{amount: int, instalment: int, first_month: string, day: string, account_id: string, note: ?string}  $data
     *
     * @throws StaffMoneyException|\App\Modules\Ledger\Support\PostingException not_asked, own, account, over_limit
     */
    public static function approve(StaffAdvance $advance, array $data, string $userId): StaffAdvance
    {
        return self::under($advance, function (StaffAdvance $row) use ($data, $userId) {
            self::mustBeAsked($row);
            self::notOwn($row->employee, $userId);
            self::mustFit($row->employee, $data['amount'], $row);
            $row->forceFill(['amount_paisa' => $data['amount'], 'instalment_paisa' => min($data['instalment'], $data['amount']), 'first_month' => $data['first_month']]);
            self::pay($row, $data['day'], $data['account_id'], $userId, $data['note']);
        });
    }

    /** @throws StaffMoneyException not_asked, own */
    public static function refuse(StaffAdvance $advance, string $note, string $userId): StaffAdvance
    {
        return self::under($advance, function (StaffAdvance $row) use ($note, $userId) {
            self::mustBeAsked($row);
            self::notOwn($row->employee, $userId);
            $row->forceFill(['state' => StaffAdvance::REFUSED, 'decided_by' => $userId, 'decided_at' => now(), 'decision_note' => $note])->save();
            self::audit($row, 'refused');
            DB::afterCommit(fn () => StaffMoneyNotices::advance($row, 'refused', $userId));
        });
    }

    /** By the employee, while nobody has decided. @throws StaffMoneyException not_asked */
    public static function withdraw(StaffAdvance $advance, string $userId): StaffAdvance
    {
        return self::under($advance, function (StaffAdvance $row) use ($userId) {
            self::mustBeAsked($row);
            $row->forceFill(['state' => StaffAdvance::WITHDRAWN, 'cancelled_by' => $userId, 'cancelled_at' => now()])->save();
            self::audit($row, 'withdrawn');
        });
    }

    /**
     * What stands on 1110 from before gets a plan; the books do not change.
     *
     * @throws StaffMoneyException nothing_loose, more_than_loose
     */
    public static function adopt(Employee $employee, int $amount, int $instalment, string $firstMonth, ?string $reason, string $userId): StaffAdvance
    {
        return DB::transaction(function () use ($employee, $amount, $instalment, $firstMonth, $reason, $userId) {
            $employee = self::hold($employee);
            $loose = self::loose($employee);

            if ($loose <= 0 || $amount > $loose) {
                throw new StaffMoneyException($loose <= 0 ? 'nothing_loose' : 'more_than_loose', ['left' => Money::show(max(0, $loose))], 'amount');
            }

            $row = self::make($employee, $amount, $instalment, $firstMonth, $reason, $userId);
            $row->forceFill(['state' => StaffAdvance::GIVEN, 'source' => StaffAdvance::BEFORE, 'given_on' => Employees::today(), 'decided_by' => $userId, 'decided_at' => now()])->save();
            self::audit($row, 'adopted');

            return $row;
        });
    }

    /** Paid back in money. @throws StaffMoneyException|\App\Modules\Ledger\Support\PostingException not_given, more_than_left, account */
    public static function payBack(StaffAdvance $advance, int $amount, string $accountId, string $day, string $key, string $userId): StaffAdvance
    {
        return self::under($advance, function (StaffAdvance $row) use ($amount, $accountId, $day, $key, $userId) {
            if (StaffAdvanceEntry::query()->withoutGlobalScope('business')->where('business_id', $row->business_id)->where('form_key', $key)->exists()) {
                return;
            }

            self::mustBeGiven($row);
            self::mustBeAccount($row, $accountId);
            $left = self::left([$row])[(string) $row->getKey()];

            if ($amount > $left) {
                throw new StaffMoneyException('more_than_left', ['number' => Display::digits($row->number), 'left' => Money::show($left)], 'amount');
            }

            if ($row->given_on !== null && $row->source === StaffAdvance::MONEY && $day < $row->given_on->toDateString()) {
                throw new StaffMoneyException('before_given', ['day' => Display::date($row->given_on)], 'day');
            }

            $entry = new StaffAdvanceEntry;
            $entry->forceFill(['business_id' => $row->business_id, 'staff_advance_id' => $row->getKey(), 'employee_id' => $row->employee_id, 'kind' => StaffAdvanceEntry::MONEY, 'amount_paisa' => $amount, 'day' => $day, 'account_id' => $accountId, 'form_key' => $key, 'created_by' => $userId])->save();
            Posting::post(
                // Batch 30 (M48.05): back into the fund it came from.
                business: (string) $row->business_id, date: $day, dimensions: ['fund_id' => Posting::find((string) $row->business_id, $row)?->lines->first()?->fund_id],
                lines: [['account' => $accountId, 'debit' => $amount], ['account' => (string) StaffMoneySettings::get('accounts.advance'), 'credit' => $amount, 'party_id' => (string) $row->party_id]],
                source: $entry, memo: __('staff_advances.memo.back', ['number' => $row->number], 'bn'), rule: 'staff_advance_back.v1', userId: $userId,
            );
            self::audit($row, 'paid_back');
        });
    }

    /** A payment in money was a mistake. @throws StaffMoneyException|\App\Modules\Ledger\Support\PostingException entry_gone */
    public static function undoBack(StaffAdvance $advance, string $entryId, string $reason, string $userId): StaffAdvance
    {
        return self::under($advance, function (StaffAdvance $row) use ($entryId, $reason, $userId) {
            $entry = StaffAdvanceEntry::query()->withoutGlobalScope('business')->where('staff_advance_id', $row->getKey())->where('kind', StaffAdvanceEntry::MONEY)->where('live', true)->whereKey($entryId)->lockForUpdate()->first()
                ?? throw new StaffMoneyException('entry_gone');
            $undone = Posting::reverse(Posting::find((string) $row->business_id, $entry) ?? throw new StaffMoneyException('entry_gone'), $reason, userId: $userId);
            // Batch 30 (M48.05): the fund may have spent it.
            ($fund = $undone->lines()->value('fund_id')) === null || Funds::stillHolds((string) $row->business_id, (string) $fund);
            $entry->forceFill(['live' => false, 'undone_by' => $userId, 'undone_at' => now(), 'undone_reason' => $reason])->save();
            self::audit($row, 'back_undone', ['reason' => $reason]);
        });
    }

    /** Nothing is taken from the salary of a month. @throws StaffMoneyException not_given, put_off_twice, month_taken, month_past */
    public static function putOff(StaffAdvance $advance, string $month, string $reason, string $userId): StaffAdvance
    {
        return self::under($advance, function (StaffAdvance $row) use ($month, $reason, $userId) {
            self::mustBeOpen($row);
            $label = ['month' => MonthClose::label($month)];

            if ($month < $row->first_month) {
                throw new StaffMoneyException('month_early', ['month' => MonthClose::label($row->first_month)], 'month');
            }

            if (StaffAdvanceChange::query()->withoutGlobalScope('business')->where('staff_advance_id', $row->getKey())->where('kind', StaffAdvanceChange::PUT_OFF)->where('month', $month)->exists()) {
                throw new StaffMoneyException('put_off_twice', $label, 'month');
            }

            if (StaffAdvanceEntry::query()->withoutGlobalScope('business')->where('staff_advance_id', $row->getKey())->where('live', true)->where('kind', StaffAdvanceEntry::SALARY)->where('month', $month)->exists()) {
                throw new StaffMoneyException('month_taken', $label, 'month');
            }

            self::change($row, ['kind' => StaffAdvanceChange::PUT_OFF, 'month' => $month, 'reason' => $reason, 'user_id' => $userId]);
            self::audit($row, 'put_off', ['month' => $month, 'reason' => $reason]);
        });
    }

    /** Another amount a month from now on. @throws StaffMoneyException not_given, nothing_changed */
    public static function replan(StaffAdvance $advance, int $instalment, string $reason, string $userId): StaffAdvance
    {
        return self::under($advance, function (StaffAdvance $row) use ($instalment, $reason, $userId) {
            self::mustBeOpen($row);
            $instalment = min($instalment, $row->amount_paisa);

            if ($instalment === $row->instalment_paisa) {
                throw new StaffMoneyException('nothing_changed', [], 'instalment');
            }

            self::change($row, ['kind' => StaffAdvanceChange::INSTALMENT, 'old_paisa' => $row->instalment_paisa, 'new_paisa' => $instalment, 'reason' => $reason, 'user_id' => $userId]);
            $row->forceFill(['instalment_paisa' => $instalment])->save();
            self::audit($row, 'replanned', ['reason' => $reason]);
        });
    }

    /** Given by mistake: only while nothing came back. @throws StaffMoneyException|\App\Modules\Ledger\Support\PostingException not_given, came_back */
    public static function cancel(StaffAdvance $advance, string $reason, string $userId): StaffAdvance
    {
        return self::under($advance, function (StaffAdvance $row) use ($reason, $userId) {
            self::mustBeGiven($row);

            if (StaffAdvanceEntry::query()->withoutGlobalScope('business')->where('staff_advance_id', $row->getKey())->where('live', true)->exists()) {
                throw new StaffMoneyException('came_back', ['number' => Display::digits($row->number)]);
            }

            if ($row->source === StaffAdvance::MONEY) {
                Posting::reverse(Posting::find((string) $row->business_id, $row) ?? throw new StaffMoneyException('entry_gone'), $reason, userId: $userId);
            }

            $row->forceFill(['state' => StaffAdvance::CANCELLED, 'cancelled_by' => $userId, 'cancelled_at' => now(), 'cancel_reason' => $reason])->save();
            self::audit($row, 'cancelled', ['reason' => $reason]);
            DB::afterCommit(fn () => StaffMoneyNotices::advance($row, 'cancelled', $userId));
        });
    }

    /** Whole taka a month for so many months; the last one is what is left. */
    public static function instalment(int $amount, int $months): int
    {
        return min($amount, 100 * intdiv($amount + 100 * $months - 1, 100 * $months));
    }

    /** What the limit of the business allows on top of what is out; null = no limit, or no pay is known. */
    public static function room(Employee $employee): ?int
    {
        $percent = (int) StaffMoneySettings::of($employee->business)['limit_percent'];
        $pay = $percent === 0 ? null : MonthPay::of($employee);

        return $pay === null ? null : intdiv($pay * $percent, 100) - max(0, StaffBook::outOf($employee));
    }

    /** The months to come of a plan, for the page: month => paisa. @return array<string, int> */
    public static function plan(StaffAdvance $advance, int $left, int $most = 12): array
    {
        $off = $advance->planChanges->where('kind', StaffAdvanceChange::PUT_OFF)->pluck('month')->all();
        $taken = $advance->entries->where('live', true)->where('kind', StaffAdvanceEntry::SALARY)->max('month');
        // The salary of the month before is often still to be made.
        $month = max($advance->first_month, Carbon::parse(Employees::today())->startOfMonth()->subMonth()->format('Y-m'), $taken === null ? '' : self::next($taken));
        $out = [];

        while ($left > 0 && count($out) < $most) {
            if (! in_array($month, $off, true)) {
                $out[$month] = min($left, $advance->instalment_paisa);
                $left -= $out[$month];
            }

            $month = self::next($month);
        }

        return $out;
    }

    public static function next(string $month): string
    {
        return Carbon::parse($month.'-01')->addMonth()->format('Y-m');
    }

    // ------------------------------------------------------------------ steps

    private static function make(Employee $employee, int $amount, int $instalment, string $firstMonth, ?string $reason, string $userId): StaffAdvance
    {
        $row = new StaffAdvance;
        $row->forceFill([
            'business_id' => $employee->business_id, 'employee_id' => $employee->getKey(), 'party_id' => $employee->party_id, 'number' => StaffHold::nextNumber((string) $employee->business_id, 'staff_advances', (string) StaffMoneySettings::get('advance_prefix')),
            'source' => StaffAdvance::MONEY, 'amount_paisa' => $amount, 'instalment_paisa' => min($instalment, $amount), 'first_month' => $firstMonth, 'reason' => $reason, 'asked_by' => $userId,
        ])->setRelation('employee', $employee);

        return $row;
    }

    /** The money goes out and stands on 1110. */
    private static function pay(StaffAdvance $row, string $day, string $accountId, string $userId, ?string $note): StaffAdvance
    {
        self::mustBeAccount($row, $accountId);
        $row->forceFill(['state' => StaffAdvance::GIVEN, 'given_on' => $day, 'account_id' => $accountId, 'decided_by' => $userId, 'decided_at' => now(), 'decision_note' => $note])->save();
        // Batch 30 (M48.05): out of the fund the form names.
        Funds::posting(Business::query()->findOrFail($row->business_id), 'staff_advance_pay', fn (array $fund) => Posting::post(
            business: (string) $row->business_id, date: $day, dimensions: $fund,
            lines: [['account' => (string) StaffMoneySettings::get('accounts.advance'), 'debit' => $row->amount_paisa, 'party_id' => (string) $row->party_id], ['account' => $accountId, 'credit' => $row->amount_paisa]],
            // No name: the cash book is read by more people than may see salaries.
            source: $row, memo: __('staff_advances.memo.given', ['number' => $row->number], 'bn'), rule: 'staff_advance.v1', userId: $userId,
        ));
        self::audit($row, 'given');
        DB::afterCommit(fn () => StaffMoneyNotices::advance($row, 'given', $userId));

        return $row;
    }

    /** @throws StaffMoneyException over_limit */
    private static function mustFit(Employee $employee, int $amount, ?StaffAdvance $asked = null): void
    {
        if (StaffMoneySettings::of($employee->business)['over'] !== 'refuse') {
            return;
        }

        $room = self::room($employee);

        if ($room !== null && $amount > $room) {
            throw new StaffMoneyException('over_limit', ['left' => Money::show(max(0, $room))], 'amount');
        }
    }

    /** @throws StaffMoneyException account */
    private static function mustBeAccount(StaffAdvance $row, string $accountId): void
    {
        StaffBook::isMoneyAccount((string) $row->business_id, $accountId) || throw new StaffMoneyException('account', [], 'account_id');
    }

    /** @throws StaffMoneyException not_asked */
    private static function mustBeAsked(StaffAdvance $row): void
    {
        $row->isAsked() || throw new StaffMoneyException('not_asked', ['state' => $row->stateLabel()]);
    }

    /** @throws StaffMoneyException not_given */
    private static function mustBeGiven(StaffAdvance $row): void
    {
        $row->isGiven() || throw new StaffMoneyException('not_given', ['state' => $row->stateLabel()]);
    }

    /** @throws StaffMoneyException not_given, all_back */
    private static function mustBeOpen(StaffAdvance $row): void
    {
        self::mustBeGiven($row);
        self::left([$row])[(string) $row->getKey()] > 0 || throw new StaffMoneyException('all_back', ['number' => Display::digits($row->number)]);
    }

    /** Nobody decides about his own unless he is the owner. @throws StaffMoneyException own */
    public static function notOwn(Employee $employee, string $userId): void
    {
        if (StaffMoneyNotices::loginOf($employee) === $userId && (string) $employee->business->owner_id !== $userId && $employee->membership?->role?->key !== \App\Models\Role::OWNER) {
            throw new StaffMoneyException('own');
        }
    }

    private static function hold(Employee $employee): Employee
    {
        return StaffHold::people((string) $employee->business_id, [(string) $employee->getKey()])->sole();
    }

    /** Run on the held rows; the caller's model gets the new values. @param Closure(StaffAdvance): mixed $do */
    private static function under(StaffAdvance $advance, Closure $do): StaffAdvance
    {
        return DB::transaction(function () use ($advance, $do) {
            $employee = StaffHold::people((string) $advance->business_id, [(string) $advance->employee_id])->sole();
            $row = StaffAdvance::query()->withoutGlobalScope('business')->whereKey($advance->getKey())->lockForUpdate()->firstOrFail();
            $row->setRelation('employee', $employee);
            $do($row);
            $advance->setRawAttributes($row->getAttributes(), true)->setRelations($row->getRelations());

            return $advance;
        });
    }

    /** @param array<string, mixed> $values */
    private static function change(StaffAdvance $row, array $values): void
    {
        (new StaffAdvanceChange)->forceFill(['business_id' => $row->business_id, 'staff_advance_id' => $row->getKey(), 'created_at' => now()] + $values)->save();
    }

    /** Whose and which, never how much: more people read the change log than may see salaries. @param array<string, mixed> $more */
    private static function audit(StaffAdvance $row, string $key, array $more = []): void
    {
        Audit::record('hr.salary.advance_'.$key, $row, summary: __('staff_advances.audit.'.$key, ['number' => $row->number, 'name' => $row->employee->auditLabel()], 'bn'), meta: $more, business: (string) $row->business_id);
    }
}
