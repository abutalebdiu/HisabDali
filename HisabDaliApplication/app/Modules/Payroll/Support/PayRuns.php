<?php

namespace App\Modules\Payroll\Support;

use App\Models\Business;
use App\Models\Membership;
use App\Models\Role;
use App\Modules\Hr\Support\AttendanceBook;
use App\Modules\Hr\Support\AttendanceWriter;
use App\Modules\Hr\Support\Employees;
use App\Modules\Hr\Support\HrException;
use App\Modules\Hr\Support\MonthClose;
use App\Modules\Ledger\Support\BooksLock;
use App\Modules\Payroll\Models\PayBonus;
use App\Modules\Payroll\Models\PayChange;
use App\Modules\Payroll\Models\PayLine;
use App\Modules\Payroll\Models\PayRun;
use App\Modules\StaffMoney\Support\Advances;
use App\Modules\StaffMoney\Support\StaffHold;
use App\Modules\StaffMoney\Support\StaffPayments;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * M79.05, M79.08 The only writer of pay_runs, pay_lines and pay_changes.
 *
 *  - draft(): the salary of a closed month, or a bonus of its own; worked
 *    out again as often as wanted (work()) until it is approved;
 *  - change(), typed(): more or less by hand with why, piece counts and
 *    commission; every change makes it a draft again;
 *  - check(), then approve(): the figures are worked out once more, and when
 *    anything moved since they were looked at nothing is approved. Then they
 *    stay as they are, the books are written (PayPosting) and instalments of
 *    advances are marked as paid back;
 *  - reverse(): the whole run with a reason, only while nobody of it was paid.
 *
 * Locks are always taken in this order: business, employees (StaffHold),
 * month, run; so an approval, a payment or an advance and opening the
 * month again cannot pass each other. The change log says who did what to
 * whose pay, without amounts. Added by hand (batch 19).
 */
final class PayRuns
{
    /** Warnings that have to be ticked as seen before an approval. */
    public const LOOK = ['no_structure', 'part_without', 'not_marked', 'no_times', 'no_pieces', 'no_commission', 'commission_no_login', 'salon_open', 'salon_none', 'salon_here', 'cut_short', 'on_leave', 'tax_no_year', 'kept_short'];

    // ------------------------------------------------------------------ for StaffMoney (M79.06, M79.09)

    /** What an approved run owes each employee. @return array<string, int> employee id => net paisa */
    public static function payable(Business $business, string $runId): array
    {
        return PayLine::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('pay_run_id', $runId)->where('net_paisa', '>', 0)
            ->whereHas('run', fn ($q) => $q->where('state', PayRun::APPROVED))->pluck('net_paisa', 'employee_id')->map(fn ($v) => (int) $v)->all();
    }

    /** "Salary 12-2026", or the name of the bonus. */
    public static function label(string $runId): string
    {
        // Batch 26 (M79.11): a final settlement takes back advances the same way.
        return (string) (PayRun::query()->withoutGlobalScope('business')->with('bonus')->find($runId)?->title() ?? \App\Modules\StaffLeaving\Support\Settlements::label($runId));
    }

    /**
     * Approved and reversed pay of one employee, newest first.
     *
     * @return list<array{month: string, kind: string, title: string, gross_paisa: int, net_paisa: int, run_id: string, line_id: string, state: string}>
     */
    public static function lines(Business $business, string $employeeId): array
    {
        return PayLine::query()->withoutGlobalScope('business')->where('pay_lines.business_id', $business->getKey())->where('employee_id', $employeeId)
            ->whereHas('run', fn ($q) => $q->whereIn('state', [PayRun::APPROVED, PayRun::REVERSED]))->with('run.bonus')->get()
            ->sortByDesc(fn (PayLine $l) => $l->run->month.$l->run->approved_at)->values()
            ->map(fn (PayLine $l) => ['month' => (string) $l->run->month, 'kind' => (string) $l->run->kind, 'title' => $l->run->title(), 'gross_paisa' => $l->gross_paisa, 'net_paisa' => $l->net_paisa, 'run_id' => (string) $l->pay_run_id, 'line_id' => (string) $l->getKey(), 'state' => (string) $l->run->state])->all();
    }

    /** For MonthClose::reopen(), which holds the month: not while a salary (or a bonus for attendance) stands on it. @throws HrException month_paid */
    public static function mayReopen(Business $business, string $month): void
    {
        $stands = PayRun::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('month', $month)->where('state', PayRun::APPROVED)
            ->where(fn ($q) => $q->where('kind', 'salary')->orWhereHas('bonus', fn ($b) => $b->where('kind', 'attendance')))->exists();

        if ($stands) {
            throw new HrException('month_paid', ['month' => MonthClose::label($month)], 'month');
        }
    }

    // ------------------------------------------------------------------ making

    /** @throws PayrollException month_open, already, cancelled */
    public static function draft(Business $business, string $month, string $userId, ?PayBonus $bonus = null): PayRun
    {
        $month = $bonus === null ? $month : (string) $bonus->month;

        try {
            return DB::transaction(function () use ($business, $month, $bonus, $userId) {
                // NO KEY: somebody who writes attendance holds the month and only points to the business.
                Business::query()->whereKey($business->getKey())->lock('for no key update')->first();
                $bonus = $bonus === null ? null : PayBonus::query()->withoutGlobalScope('business')->whereKey($bonus->getKey())->lockForUpdate()->firstOrFail();

                if ($bonus !== null && ($bonus->cancelled_at !== null || $bonus->pay_with !== 'own')) {
                    throw new PayrollException('cancelled', [], 'month');
                }

                if ($bonus === null || $bonus->kind === 'attendance') {
                    self::needClosed($business, $month);
                }

                $before = PayRun::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('kind', $bonus === null ? 'salary' : 'bonus')->where('month', $month)
                    ->when($bonus, fn ($q) => $q->where('pay_bonus_id', $bonus->getKey()))->where('state', PayRun::REVERSED)->orderByDesc('reversed_at')->first();
                $run = new PayRun;
                $run->forceFill(['business_id' => $business->getKey(), 'kind' => $bonus === null ? 'salary' : 'bonus', 'month' => $month, 'pay_bonus_id' => $bonus?->getKey(), 'created_by' => $userId])->save();
                self::startFrom($before, $run);
                self::keep($business, $run, PayWork::lines($business, $run));
                Audit::record('hr.payroll.drafted', $run, summary: __('payroll.audit.drafted', ['title' => $run->title('bn')], 'bn'), meta: ['people' => $run->people], business: $business);

                return $run;
            });
        } catch (UniqueConstraintViolationException) {
            throw new PayrollException('already', [], 'month');
        }
    }

    /** Work everything out again from what is written now. @throws PayrollException state, month_open */
    public static function work(PayRun $run): PayRun
    {
        return self::open($run, function (PayRun $row, Business $business) {
            self::toDraft($row);
            self::keep($business, $row, PayWork::lines($business, $row));
        });
    }

    /**
     * Piece counts (id => thousandths) and the commission of the month, typed.
     *
     * @param  array<string, int>  $pieces
     *
     * @throws PayrollException state, own, reason_needed
     */
    public static function typed(PayRun $run, PayLine $line, array $pieces, ?int $commission, ?string $reason, string $userId): PayRun
    {
        return self::open($run, function (PayRun $row, Business $business) use ($line, $pieces, $commission, $reason, $userId) {
            $mine = self::lineOf($row, $line);
            Structures::notOwn($mine->employee()->firstOrFail(), $userId);
            // The tax of the month changed by hand (batch 26) stays; it is no piece count.
            $tax = array_intersect_key((array) $mine->inputs, ['tax_paisa' => 1, 'tax_why' => 1]);
            $old = array_diff_key((array) $mine->inputs, $tax);
            $new = array_filter(['pieces' => array_filter($pieces) ?: null, 'commission_paisa' => $commission], fn ($v) => $v !== null);

            if (PayMath::plain($old) === PayMath::plain($new)) {
                return;
            }

            if ($old !== [] && blank($reason)) {
                throw new PayrollException('reason_needed', [], 'reason');
            }

            $mine->forceFill(['inputs' => $new + $tax])->save();
            self::toDraft($row);
            self::keep($business, $row, PayWork::lines($business, $row, (string) $mine->employee_id), (string) $mine->employee_id);
            Audit::record('hr.payroll.typed', $mine, summary: __('payroll.audit.typed', ['name' => $mine->auditLabel(), 'title' => $row->title('bn')], 'bn'), meta: array_filter(['reason' => $reason, 'run' => (string) $row->getKey()]), business: $business);
        });
    }

    /**
     * M79.10 (batch 26): the tax of the month another than worked out, with why; null = as worked out again.
     *
     * @throws PayrollException state, own
     */
    public static function tax(PayRun $run, PayLine $line, ?int $amount, ?string $reason, string $userId): PayRun
    {
        return self::open($run, function (PayRun $row, Business $business) use ($line, $amount, $reason, $userId) {
            $mine = self::lineOf($row, $line);
            Structures::notOwn($mine->employee()->firstOrFail(), $userId);
            $rest = array_diff_key((array) $mine->inputs, ['tax_paisa' => 1, 'tax_why' => 1]);
            $mine->forceFill(['inputs' => $rest + ($amount === null ? [] : ['tax_paisa' => $amount, 'tax_why' => $reason])])->save();
            self::toDraft($row);
            self::keep($business, $row, PayWork::lines($business, $row, (string) $mine->employee_id), (string) $mine->employee_id);
            Audit::record('hr.payroll.tax', $mine, summary: __('payroll.audit.tax'.($amount === null ? '_back' : ''), ['name' => $mine->auditLabel(), 'title' => $row->title('bn')], 'bn'), meta: array_filter(['reason' => $reason, 'run' => (string) $row->getKey()]), business: $business);
        });
    }

    /** @throws PayrollException state, own, too_many, fine_limit, too_much */
    public static function change(PayRun $run, PayLine $line, string $kind, int $amount, string $reason, string $userId): PayRun
    {
        return self::open($run, function (PayRun $row, Business $business) use ($line, $kind, $amount, $reason, $userId) {
            $mine = self::lineOf($row, $line);
            Structures::notOwn($mine->employee()->firstOrFail(), $userId);
            $have = $row->handChanges()->whereNull('removed_at')->where('employee_id', $mine->employee_id)->get();

            if ($have->count() >= (int) PayrollSettings::get('changes_max')) {
                throw new PayrollException('too_many', ['most' => Display::number((int) PayrollSettings::get('changes_max'))], 'amount');
            }

            $most = (int) PayrollSettings::of($business)['fine_max_percent'];

            if ($kind === 'fine' && $most > 0 && ($have->where('kind', 'fine')->sum('amount_paisa') + $amount) * 100 > $mine->gross_paisa * $most) {
                throw new PayrollException('fine_limit', ['percent' => Display::number($most)], 'amount');
            }

            if ($kind !== 'plus' && $amount > $mine->gross_paisa - $mine->cut_paisa) {
                throw new PayrollException('too_much', ['left' => \App\Modules\Ledger\Support\Money::show($mine->gross_paisa - $mine->cut_paisa)], 'amount');
            }

            (new PayChange)->forceFill(['business_id' => $business->getKey(), 'pay_run_id' => $row->getKey(), 'employee_id' => $mine->employee_id, 'kind' => $kind, 'amount_paisa' => $amount, 'reason' => $reason, 'created_by' => $userId])->save();
            self::toDraft($row);
            self::keep($business, $row, PayWork::lines($business, $row, (string) $mine->employee_id), (string) $mine->employee_id);
            Audit::record('hr.payroll.changed', $mine, summary: __('payroll.audit.changed_'.$kind, ['name' => $mine->auditLabel(), 'title' => $row->title('bn')], 'bn'), meta: ['reason' => $reason, 'run' => (string) $row->getKey()], business: $business);
        });
    }

    /** @throws PayrollException state */
    public static function unchange(PayRun $run, PayLine $line, string $changeId, string $userId): PayRun
    {
        return self::open($run, function (PayRun $row, Business $business) use ($line, $changeId, $userId) {
            $mine = self::lineOf($row, $line);
            Structures::notOwn($mine->employee()->firstOrFail(), $userId);
            $change = $row->handChanges()->whereNull('removed_at')->where('employee_id', $mine->employee_id)->whereKey($changeId)->first();

            if ($change === null) {
                return;
            }

            $change->forceFill(['removed_at' => now(), 'removed_by' => $userId])->save();
            self::toDraft($row);
            self::keep($business, $row, PayWork::lines($business, $row, (string) $mine->employee_id), (string) $mine->employee_id);
            Audit::record('hr.payroll.change_removed', $mine, summary: __('payroll.audit.change_removed', ['name' => $mine->auditLabel(), 'title' => $row->title('bn')], 'bn'), meta: ['reason' => $change->reason, 'run' => (string) $row->getKey()], business: $business);
        });
    }

    /** Somebody has gone through it. @throws PayrollException state, seen_other */
    public static function check(PayRun $run, int $version, string $userId): PayRun
    {
        return self::open($run, function (PayRun $row, Business $business) use ($version, $userId) {
            if ($row->state !== PayRun::DRAFT) {
                throw new PayrollException('state', ['state' => __('payroll.states.'.$row->state)]);
            }

            self::sameAsSeen($row, $version);
            $row->forceFill(['state' => PayRun::CHECKED, 'checked_by' => $userId, 'checked_at' => now()])->save();
            Audit::record('hr.payroll.checked', $row, summary: __('payroll.audit.checked', ['title' => $row->title('bn')], 'bn'), business: $business);
        });
    }

    /** A draft that is not wanted goes; nothing of it was in the books. @throws PayrollException state */
    public static function drop(PayRun $run): PayRun
    {
        return self::open($run, function (PayRun $row, Business $business) {
            $row->forceFill(['state' => PayRun::DROPPED])->save();
            Audit::record('hr.payroll.dropped', $row, summary: __('payroll.audit.dropped', ['title' => $row->title('bn')], 'bn'), business: $business);
        }, needClosed: false);
    }

    /**
     * The same person may approve what they checked only when nobody else
     * could (or the business said so).
     */
    public static function needsOther(Business $business, PayRun $run, string $userId): bool
    {
        if (! PayrollSettings::of($business)['two_people'] || (string) $run->checked_by !== $userId) {
            return false;
        }

        return Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Membership::ACTIVE)->whereNotNull('user_id')->where('user_id', '<>', $userId)->with('role')->get()
            ->contains(fn (Membership $m) => $m->role?->key === Role::OWNER || in_array('hr.salary.approve', $m->role?->permissionKeys() ?? [], true));
    }

    /**
     * @throws PayrollException state, seen_other, other_person, moved, look_first, nothing
     * @throws \App\Modules\StaffMoney\Support\StaffMoneyException
     * @throws \App\Modules\Ledger\Support\PostingException
     */
    public static function approve(PayRun $run, int $version, bool $looked, string $userId): PayRun
    {
        return DB::transaction(function () use ($run, $version, $looked, $userId) {
            $business = Business::query()->whereKey($run->business_id)->lock(BooksLock::MODE)->firstOrFail();
            $people = self::holdPeople($business, $run);
            self::needsMonth($run) && self::needClosed($business, (string) $run->month);
            $row = self::hold($run);

            if ($row->state !== PayRun::CHECKED) {
                throw new PayrollException('state', ['state' => __('payroll.states.'.$row->state)]);
            }

            self::sameAsSeen($row, $version);

            if (self::needsOther($business, $row, $userId)) {
                throw new PayrollException('other_person');
            }

            $lines = $row->lines()->get()->keyBy(fn (PayLine $l) => (string) $l->employee_id);

            if (! self::isSame($lines, PayWork::lines($business, $row)) || array_diff($lines->keys()->all(), $people) !== []) {
                throw new PayrollException('moved');
            }

            if (! $looked && $lines->contains(fn (PayLine $l) => array_intersect(self::LOOK, array_column((array) $l->warnings, 'key')) !== [])) {
                throw new PayrollException('look_first', [], 'looked');
            }

            if ((int) $lines->sum('gross_paisa') === 0) {
                throw new PayrollException('nothing');
            }

            $day = $row->kind === 'salary' ? AttendanceBook::span((string) $row->month)[1] : Employees::today();
            $entries = PayPosting::post($business, $row, $lines->values(), $day, $userId);
            \App\Modules\StaffFunds\Support\SalaryKept::approved($business, $row, $lines, $day, $userId);
            $taken = $lines->map(fn (PayLine $l) => array_map(fn ($i) => ['advance_id' => (string) $i['ref'], 'amount_paisa' => (int) $i['amount']], $l->side('advance')))->filter()->all();
            $taken === [] || Advances::recovered($business, (string) $row->getKey(), (string) $row->month, $taken);
            $row->forceFill(['state' => PayRun::APPROVED, 'approved_by' => $userId, 'approved_at' => now(), 'entry_date' => $day, 'entries' => $entries])->save();
            Audit::record('hr.payroll.approved', $row, summary: __('payroll.audit.approved', ['title' => $row->title('bn')], 'bn'), meta: ['people' => $row->people, 'looked' => $looked, 'checked_by' => (string) $row->checked_by], business: $business);
            DB::afterCommit(fn () => Payslips::tell($business, $row));

            return self::back($run, $row);
        });
    }

    /**
     * Only while nobody of it was paid: neither by the payments of this run,
     * nor so that less is owed to somebody than this run gave them.
     *
     * @throws PayrollException state, paid, tax_deposited, fund_moved
     * @throws \App\Modules\Ledger\Support\PostingException
     */
    public static function reverse(PayRun $run, string $reason, string $userId): PayRun
    {
        return DB::transaction(function () use ($run, $reason, $userId) {
            $business = Business::query()->whereKey($run->business_id)->lock(BooksLock::MODE)->firstOrFail();
            self::holdPeople($business, $run);
            self::needsMonth($run) && AttendanceWriter::lockMonth($business, (string) $run->month);
            $row = self::hold($run);

            if ($row->state !== PayRun::APPROVED) {
                throw new PayrollException('state', ['state' => __('payroll.states.'.$row->state)]);
            }

            $lines = $row->lines()->get();
            $paid = StaffPayments::paidForRun($business, (string) $row->getKey());
            $owed = PayPosting::owed($business, $lines->pluck('party_id')->map(fn ($id) => (string) $id)->all());
            $stopped = $lines->filter(fn (PayLine $l) => $l->net_paisa > 0 && (($paid[(string) $l->employee_id] ?? 0) > 0 || ($owed[(string) $l->party_id] ?? 0) < $l->net_paisa));

            if ($stopped->isNotEmpty()) {
                throw new PayrollException('paid', ['names' => $stopped->take(5)->pluck('name')->join(', '), 'count' => Display::number($stopped->count())]);
            }

            \App\Modules\StaffFunds\Support\SalaryKept::reversed($business, $row);
            PayPosting::reverse($business, $row, $reason, $userId);
            Advances::unrecovered($business, (string) $row->getKey());
            $row->forceFill(['state' => PayRun::REVERSED, 'reversed_by' => $userId, 'reversed_at' => now(), 'reverse_reason' => $reason])->save();
            Audit::record('hr.payroll.reversed', $row, summary: __('payroll.audit.reversed', ['title' => $row->title('bn')], 'bn'), meta: ['reason' => $reason, 'people' => $row->people], business: $business);

            return self::back($run, $row);
        });
    }

    // ------------------------------------------------------------------ steps

    /** Work on a run that is not approved yet, on its locked row. */
    private static function open(PayRun $run, \Closure $do, bool $needClosed = true): PayRun
    {
        return DB::transaction(function () use ($run, $do, $needClosed) {
            $business = Business::query()->whereKey($run->business_id)->lock(BooksLock::MODE)->firstOrFail();
            $needClosed && self::needsMonth($run) && self::needClosed($business, (string) $run->month);
            $row = self::hold($run);

            if (! $row->isOpen()) {
                throw new PayrollException('state', ['state' => __('payroll.states.'.$row->state)]);
            }

            $do($row, $business);

            return self::back($run, $row);
        });
    }

    private static function hold(PayRun $run): PayRun
    {
        return PayRun::query()->withoutGlobalScope('business')->whereKey($run->getKey())->with('bonus')->lockForUpdate()->firstOrFail();
    }

    /** Everybody of the run, held the way StaffMoney holds them when it pays. @return list<string> employee ids */
    private static function holdPeople(Business $business, PayRun $run): array
    {
        return array_map('strval', StaffHold::people($business, PayLine::query()->withoutGlobalScope('business')->where('pay_run_id', $run->getKey())->pluck('employee_id')->all())->keys()->all());
    }

    private static function needsMonth(PayRun $run): bool
    {
        return $run->kind === 'salary' || $run->bonus?->kind === 'attendance';
    }

    /** @throws PayrollException month_open */
    private static function needClosed(Business $business, string $month): void
    {
        if (! AttendanceWriter::lockMonth($business, $month)->isClosed()) {
            throw new PayrollException('month_open', ['month' => MonthClose::label($month)], 'month');
        }
    }

    /** @throws PayrollException seen_other */
    private static function sameAsSeen(PayRun $row, int $version): void
    {
        if ($row->version !== $version) {
            throw new PayrollException('seen_other');
        }
    }

    private static function lineOf(PayRun $row, PayLine $line): PayLine
    {
        return PayLine::query()->withoutGlobalScope('business')->where('pay_run_id', $row->getKey())->whereKey($line->getKey())->lockForUpdate()->firstOrFail();
    }

    private static function toDraft(PayRun $row): void
    {
        $row->forceFill(['state' => PayRun::DRAFT, 'checked_by' => null, 'checked_at' => null, 'version' => $row->version + 1])->save();
    }

    /** After a reversal the next draft starts with what was typed and changed by hand. */
    private static function startFrom(?PayRun $before, PayRun $run): void
    {
        if ($before === null) {
            return;
        }

        foreach ($before->lines()->get() as $line) {
            if ((array) $line->inputs !== []) {
                (new PayLine)->forceFill(['business_id' => $run->business_id, 'pay_run_id' => $run->getKey(), 'inputs' => $line->inputs] + $line->only(['employee_id', 'party_id', 'name', 'number']))->save();
            }
        }

        foreach ($before->handChanges()->whereNull('removed_at')->get() as $change) {
            (new PayChange)->forceFill(['business_id' => $run->business_id, 'pay_run_id' => $run->getKey()] + $change->only(['employee_id', 'kind', 'amount_paisa', 'reason', 'created_by']))->save();
        }
    }

    /** Write the worked out lines and the sums of the run. @param array<string, array<string, mixed>> $worked */
    private static function keep(Business $business, PayRun $row, array $worked, ?string $only = null): void
    {
        $have = PayLine::query()->withoutGlobalScope('business')->where('pay_run_id', $row->getKey())->when($only, fn ($q) => $q->where('employee_id', $only))->get()->keyBy(fn (PayLine $l) => (string) $l->employee_id);

        foreach ($worked as $id => $one) {
            $employee = $one['employee'];
            $line = $have[$id] ?? (new PayLine)->forceFill(['business_id' => $business->getKey(), 'pay_run_id' => $row->getKey(), 'employee_id' => $id]);
            $line->forceFill(['party_id' => $employee->party_id, 'name' => mb_substr($employee->displayName(), 0, 100), 'number' => $employee->number, 'post' => $employee->post?->name, 'inputs' => $one['inputs']] + self::figures($one))->save();
        }

        // Somebody who does not belong to the month any more (a corrected day of leaving).
        $only === null && PayLine::query()->withoutGlobalScope('business')->where('pay_run_id', $row->getKey())->whereNotIn('employee_id', array_keys($worked))->delete();
        $sum = PayLine::query()->withoutGlobalScope('business')->where('pay_run_id', $row->getKey())->toBase()
            ->selectRaw('count(*) as people, coalesce(sum(gross_paisa), 0) as gross, coalesce(sum(cut_paisa), 0) as cut, coalesce(sum(advance_paisa), 0) as advance, coalesce(sum(kept_paisa), 0) as kept, coalesce(sum(net_paisa), 0) as net')->first();
        $row->forceFill(['people' => (int) $sum->people, 'gross_paisa' => (int) $sum->gross, 'cut_paisa' => (int) $sum->cut, 'advance_paisa' => (int) $sum->advance, 'kept_paisa' => (int) $sum->kept, 'net_paisa' => (int) $sum->net, 'worked_at' => now()])->save();
    }

    /** @param array<string, mixed> $one @return array<string, mixed> */
    private static function figures(array $one): array
    {
        $line = $one['line'];

        return ['pay_kind' => $one['pay_kind'], 'facts' => $line['facts'], 'items' => $line['items'], 'warnings' => $line['warnings'], 'gross_paisa' => $line['gross'], 'cut_paisa' => $line['cut'], 'advance_paisa' => $line['advance'], 'kept_paisa' => $line['kept'], 'net_paisa' => $line['net']];
    }

    /** Are the kept lines what would be worked out now? @param \Illuminate\Support\Collection<string, PayLine> $lines @param array<string, array<string, mixed>> $worked */
    private static function isSame(\Illuminate\Support\Collection $lines, array $worked): bool
    {
        if (array_diff(array_keys($worked), $lines->keys()->all()) !== [] || count($worked) !== $lines->count()) {
            return false;
        }

        foreach ($worked as $id => $one) {
            $new = self::figures($one);

            // Through JSON, as the database gave them back.
            if (PayMath::plain(json_decode((string) json_encode($new), true)) !== PayMath::plain(json_decode((string) json_encode($lines[$id]->only(array_keys($new))), true))) {
                return false;
            }
        }

        return true;
    }

    private static function back(PayRun $run, PayRun $row): PayRun
    {
        return $run->setRawAttributes($row->getAttributes(), true)->setRelations($row->getRelations());
    }
}
